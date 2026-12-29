<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Transaction;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Rules\UniqueCanonicalUsername;
use App\Services\Admin\UserDirectoryService;
use App\Services\AuditLogger;
use App\Services\DiscordAccountService;
use App\Services\RoleDelegationService;
use App\Services\SettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly RoleDelegationService $roleDelegationService,
        private readonly UserDirectoryService $userDirectory,
    ) {}

    /**
     * @throws AuthorizationException
     */
    public function index(Request $request): View
    {
        $this->authorize('view-users');

        /** @var User $actor */
        $actor = $request->user();
        $canViewEmails = $this->userDirectory->canViewEmails($actor);
        $canViewRoles = $this->userDirectory->canViewRoles($actor);

        $stats = $this->userDirectory->stats();
        $filters = $this->userDirectory->filtersFrom($request);

        $users = $this->userDirectory
            ->directoryQuery($actor, $filters)
            ->paginate(25)
            ->withQueryString();

        $mfaRequirements = [
            'all_users' => SettingService::isMfaRequiredForAllUsers(),
            'admins' => SettingService::isMfaRequiredForAdmins(),
        ];

        return view('admin.users.index', compact(
            'users',
            'stats',
            'filters',
            'mfaRequirements',
            'canViewEmails',
            'canViewRoles'
        ));
    }

    /**
     * @throws AuthorizationException
     */
    public function edit(Request $request, User $user): View
    {
        $this->authorize('edit-users');

        /** @var User $actor */
        $actor = $request->user();
        $this->roleDelegationService->ensureCanManageUser($actor, $user);

        $canManageRoles = $actor->can('edit-roles');
        $canViewAccounts = $actor->can('view-accounts');
        $canViewMmr = $actor->can('view-mmr');
        $allRoles = $canManageRoles
            ? $this->roleDelegationService->grantableRoles($actor)
            : collect();

        $relationships = ['nation.alliance'];

        if ($canViewAccounts) {
            $relationships['accounts'] = fn ($query) => $query->orderBy('name');
        }

        if ($canViewMmr) {
            $relationships[] = 'nation.latestSignIn';
        }

        $user->load($relationships);

        $accounts = $canViewAccounts ? $user->accounts : collect();
        $accountIds = $accounts->pluck('id');

        $recentTransactions = collect();

        if ($canViewAccounts && ($accountIds->isNotEmpty() || $user->nation_id)) {
            $recentTransactionsQuery = Transaction::with(['fromAccount', 'toAccount', 'nation'])
                ->latest('created_at')
                ->limit(10);

            if ($accountIds->isNotEmpty()) {
                $recentTransactionsQuery->where(function ($query) use ($accountIds) {
                    $query->whereIn('from_account_id', $accountIds)
                        ->orWhereIn('to_account_id', $accountIds);
                });

                if ($user->nation_id) {
                    $recentTransactionsQuery->orWhere('nation_id', $user->nation_id);
                }
            } else {
                $recentTransactionsQuery->where('nation_id', $user->nation_id);
            }

            $recentTransactions = $recentTransactionsQuery->get();
        }

        $latestSignIn = $canViewMmr ? optional($user->nation)->latestSignIn : null;
        $discordAccount = DiscordAccountService::getActiveAccount($user);

        return view('admin.users.edit', compact(
            'user',
            'discordAccount',
            'allRoles',
            'accounts',
            'recentTransactions',
            'latestSignIn',
            'canManageRoles',
            'canViewAccounts',
            'canViewMmr'
        ));
    }

    /**
     * @throws AuthorizationException
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize('edit-users');

        /** @var User $actor */
        $actor = $request->user();
        $this->roleDelegationService->ensureCanManageUser($actor, $user);

        $validated = $request->validate([
            'name' => ['required', 'string', new UniqueCanonicalUsername($user->id)],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'is_admin' => ['required', 'boolean'],
            'disabled' => ['required', 'boolean'],
            'password' => ['nullable', 'confirmed', 'min:8'],
            'nation_id' => ['nullable', 'integer', 'exists:nations,id'],
            'verified_at' => ['nullable'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['exists:roles,id'],
        ]);

        [$user, $before, $beforeRoles] = DB::transaction(function () use ($actor, $user, $validated): array {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->roleDelegationService->ensureCanManageUser($actor, $user);

            $before = $user->only(['name', 'email', 'is_admin', 'disabled', 'nation_id', 'verified_at']);
            $beforeRoles = $user->roles()->pluck('roles.id')->sort()->values()->all();

            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->is_admin = (bool) $validated['is_admin'];
            $user->disabled = filter_var($validated['disabled'], FILTER_VALIDATE_BOOLEAN);
            $user->nation_id = $validated['nation_id'] ?? null;

            if (array_key_exists('verified_at', $validated)) {
                $user->verified_at = filled($validated['verified_at']) ? now() : null;
            }

            if (! empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
                TrustedDevice::query()->where('user_id', $user->id)->delete();
                $user->tokens()->delete();
            }

            if (array_key_exists('roles', $validated)) {
                $this->authorize('edit-roles');

                $requestedRoleIds = collect($validated['roles'] ?? [])
                    ->map(fn ($roleId): int => (int) $roleId)
                    ->unique()
                    ->values();
                $requestedRoles = Role::query()
                    ->with('permissions')
                    ->whereIn('id', $requestedRoleIds)
                    ->get();

                $this->roleDelegationService->ensureCanAssignRoles($actor, $requestedRoles);

                $protectedRoleIds = $user->roles()
                    ->where('protected', true)
                    ->pluck('roles.id');

                $user->roles()->sync(
                    $protectedRoleIds
                        ->concat($requestedRoles->pluck('id'))
                        ->unique()
                        ->values()
                        ->all()
                );
            }

            $user->save();

            return [$user, $before, $beforeRoles];
        });

        $after = $user->fresh()->only(['name', 'email', 'is_admin', 'disabled', 'nation_id', 'verified_at']);
        $afterRoles = $user->roles()->pluck('roles.id')->sort()->values()->all();
        $changes = [];

        foreach ($after as $field => $value) {
            $beforeValue = $before[$field] ?? null;

            if ((string) $beforeValue !== (string) $value) {
                $changes[$field] = [
                    'from' => $beforeValue,
                    'to' => $value,
                ];
            }
        }

        if ($beforeRoles !== $afterRoles) {
            $changes['roles'] = [
                'from' => $beforeRoles,
                'to' => $afterRoles,
            ];
        }

        $this->auditLogger->recordAfterCommit(
            category: 'admin',
            action: 'user_updated',
            outcome: 'success',
            severity: 'warning',
            subject: $user,
            context: [
                'changes' => $changes,
            ],
            message: 'User updated.'
        );

        return redirect()->route('admin.users.index')->with([
            'alert-message' => 'User updated successfully.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function unlinkDiscord(Request $request, User $user): RedirectResponse
    {
        $this->authorize('edit-users');

        /** @var User $actor */
        $actor = $request->user();
        $this->roleDelegationService->ensureCanManageUser($actor, $user);

        $discordAccount = DiscordAccountService::unlinkUser($user);

        $message = $discordAccount
            ? 'Discord account unlinked for this user.'
            : 'No Discord account was linked for this user.';

        if ($discordAccount) {
            $this->auditLogger->success(
                category: 'admin',
                action: 'discord_unlinked',
                subject: $user,
                context: [
                    'data' => [
                        'discord_id' => $discordAccount->discord_id,
                    ],
                ],
                message: 'Discord account unlinked.'
            );
        }

        return redirect()->route('admin.users.edit', $user)->with([
            'alert-message' => $message,
            'alert-type' => $discordAccount ? 'success' : 'info',
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function updateMfaRequirements(Request $request): RedirectResponse
    {
        $this->authorize('edit-users');
        $this->authorize('bypass-self-restrictions');

        $validated = $request->validate([
            'require_mfa_all_users' => ['nullable', 'boolean'],
            'require_mfa_admins' => ['nullable', 'boolean'],
        ]);

        $requireForAllUsers = (bool) ($validated['require_mfa_all_users'] ?? false);
        $requireForAdmins = (bool) ($validated['require_mfa_admins'] ?? false);

        $before = [
            'require_mfa_all_users' => SettingService::isMfaRequiredForAllUsers(),
            'require_mfa_admins' => SettingService::isMfaRequiredForAdmins(),
        ];

        SettingService::setMfaRequiredForAllUsers($requireForAllUsers);
        SettingService::setMfaRequiredForAdmins($requireForAdmins);

        $this->auditLogger->recordAfterCommit(
            category: 'admin',
            action: 'mfa_requirements_updated',
            outcome: 'success',
            severity: 'warning',
            context: [
                'changes' => [
                    'require_mfa_all_users' => [
                        'from' => $before['require_mfa_all_users'],
                        'to' => $requireForAllUsers,
                    ],
                    'require_mfa_admins' => [
                        'from' => $before['require_mfa_admins'],
                        'to' => $requireForAdmins,
                    ],
                ],
            ],
            message: 'MFA requirements updated.'
        );

        return redirect()->route('admin.users.index')->with([
            'alert-message' => 'MFA requirements updated successfully.',
            'alert-type' => 'success',
        ]);
    }
}
