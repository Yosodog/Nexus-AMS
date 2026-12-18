<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreApiTokenRequest;
use App\Models\TrustedDevice;
use App\Rules\UniqueCanonicalUsername;
use App\Services\AuditLogger;
use App\Services\Discord\PrivateNotificationService;
use App\Services\DiscordAccountService;
use App\Services\MemberDashboardAttentionService;
use App\Services\MemberFinanceSummaryService;
use App\Services\MemberInactivityExceptionEvaluator;
use App\Services\NationDashboardService;
use App\Services\SettingService;
use App\Services\TrustedDeviceService;
use App\Support\Api\ApiScopes;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @return Factory|View|Application|object
     */
    public function settings(Request $request): Factory|View
    {
        $user = $request->user();
        $discordAccount = DiscordAccountService::getActiveAccount($user);
        $apiTokens = $user->tokens()
            ->latest('created_at')
            ->get();
        $passkeys = $user->passkeys()
            ->latest('last_used_at')
            ->latest('created_at')
            ->get();
        $trustedDeviceService = app(TrustedDeviceService::class);
        $currentTrustedTokenHash = $trustedDeviceService->currentTokenHashFromRequest(request());
        $trustedDevices = $user->trustedDevices()
            ->where('expires_at', '>', now())
            ->latest('last_used_at')
            ->latest('created_at')
            ->get();
        $lastAuthenticationConfirmation = (int) $request->session()->get('auth.password_confirmed_at', 0);
        $hasRecentAuthentication = $lastAuthenticationConfirmation > 0
            && Date::now()->unix() - $lastAuthenticationConfirmation < (int) config('auth.password_timeout', 10800);

        return view('user.settings', [
            'user' => $user,
            'discordAccount' => $discordAccount,
            'apiTokens' => $apiTokens,
            'apiScopes' => ApiScopes::grantableTo($user),
            'apiMaxTokens' => (int) config('api.max_tokens_per_user', 10),
            'passkeys' => $passkeys,
            'hasRecentAuthentication' => $hasRecentAuthentication,
            'discordVerificationToken' => $discordAccount ? null : DiscordAccountService::getOrCreateVerificationToken($user),
            'discordVerificationRequired' => SettingService::isDiscordVerificationRequired(),
            'mfaRequiredForAllUsers' => SettingService::isMfaRequiredForAllUsers(),
            'mfaRequiredForAdmins' => SettingService::isMfaRequiredForAdmins(),
            'trustedDevices' => $trustedDevices,
            'currentTrustedTokenHash' => $currentTrustedTokenHash,
            'discordPrivateNotificationsEnabled' => SettingService::areDiscordPrivateNotificationsEnabled(),
            'discordNotificationCategories' => PrivateNotificationService::CATEGORIES,
            'discordNotificationPreferences' => app(PrivateNotificationService::class)->preferencesFor($user),
        ]);
    }

    public function updateDiscordNotificationPreferences(Request $request): RedirectResponse
    {
        $user = $request->user();
        $categories = array_keys(PrivateNotificationService::CATEGORIES);
        $validated = $request->validate([
            'categories' => ['nullable', 'array'],
            'categories.*' => ['string', 'in:'.implode(',', $categories)],
        ]);

        $selected = array_fill_keys($validated['categories'] ?? [], true);
        $notificationService = app(PrivateNotificationService::class);
        $notificationService->updatePreferences($user, $selected);
        $disabledCategories = array_values(array_diff($categories, array_keys($selected)));
        $suppressedCount = $disabledCategories === [] ? 0 : $notificationService->suppressPending($user, $disabledCategories);

        $this->auditLogger->success(
            category: 'account',
            action: 'discord_notification_preferences_updated',
            subject: $user,
            context: ['data' => ['enabled_categories' => array_keys($selected), 'suppressed_pending_count' => $suppressedCount]],
            message: 'Discord notification preferences updated.',
        );

        return redirect()->route('user.settings')->with([
            'alert-message' => 'Discord notification preferences updated.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @return RedirectResponse
     */
    public function updateSettings(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'name' => ['required', 'string', 'max:255', new UniqueCanonicalUsername($user->id)],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id], // Ensure unique email
            'password' => ['nullable', Password::defaults(), 'confirmed'],
            'current_password' => ['nullable', 'required_with:password', 'current_password:web'],
        ]);

        $before = $user->only(['name', 'email']);

        $user->name = $request->input('name');
        $user->email = $request->input('email');

        $passwordChanged = false;
        if ($request->filled('password')) {
            $user->password = Hash::make($request->input('password'));
            $passwordChanged = true;
        }

        $user->save();

        if ($passwordChanged) {
            $user->tokens()->delete();
            TrustedDevice::query()->where('user_id', $user->id)->delete();
        }

        $changes = [];
        $after = $user->only(['name', 'email']);

        foreach ($after as $field => $value) {
            if ((string) ($before[$field] ?? null) !== (string) $value) {
                $changes[$field] = [
                    'from' => $before[$field] ?? null,
                    'to' => $value,
                ];
            }
        }

        $this->auditLogger->success(
            category: 'account',
            action: 'user_settings_updated',
            subject: $user,
            context: [
                'changes' => $changes,
                'data' => [
                    'password_changed' => $passwordChanged,
                ],
            ],
            message: 'User settings updated.'
        );

        return redirect()->route('user.settings')->with('alert-message', 'Settings updated.')->with(
            'alert-type',
            'success'
        );
    }

    public function showMfaSecrets(): RedirectResponse
    {
        return redirect()
            ->route('user.settings')
            ->with('show-mfa-secrets', true);
    }

    public function revokeTrustedDevice(TrustedDevice $trustedDevice): RedirectResponse
    {
        $user = Auth::user();

        if ($trustedDevice->user_id !== $user->id) {
            abort(403);
        }

        $currentTrustedTokenHash = app(TrustedDeviceService::class)->currentTokenHashFromRequest(request());
        $clearCurrentCookie = $currentTrustedTokenHash !== null
            && hash_equals($trustedDevice->token_hash, $currentTrustedTokenHash);

        $trustedDeviceId = $trustedDevice->id;
        $trustedDevice->delete();

        if ($clearCurrentCookie) {
            Cookie::queue(Cookie::forget(TrustedDeviceService::COOKIE_NAME));
        }

        $this->auditLogger->success(
            category: 'security',
            action: 'trusted_device_revoked',
            subject: $user,
            context: [
                'data' => [
                    'trusted_device_id' => $trustedDeviceId,
                    'revoked_current_browser' => $clearCurrentCookie,
                ],
            ],
            message: 'Trusted device revoked.'
        );

        return redirect()
            ->route('user.settings')
            ->with('alert-message', 'Trusted device revoked.')
            ->with('alert-type', 'success');
    }

    public function revokeAllTrustedDevices(): RedirectResponse
    {
        $user = Auth::user();

        $deletedCount = TrustedDevice::query()->where('user_id', $user->id)->delete();
        Cookie::queue(Cookie::forget(TrustedDeviceService::COOKIE_NAME));

        $this->auditLogger->success(
            category: 'security',
            action: 'trusted_devices_revoked_all',
            subject: $user,
            context: [
                'data' => [
                    'deleted_count' => $deletedCount,
                ],
            ],
            message: 'All trusted devices revoked.'
        );

        return redirect()
            ->route('user.settings')
            ->with('alert-message', 'All trusted devices revoked.')
            ->with('alert-type', 'success');
    }

    public function storeApiToken(StoreApiTokenRequest $request): RedirectResponse
    {
        $user = Auth::user();

        $token = $user->createToken(
            $request->input('name'),
            $request->scopes(),
            $this->prepareTokenExpiration($request)
        );

        $this->auditLogger->success(
            category: 'account',
            action: 'api_token_created',
            subject: $token->accessToken,
            context: [
                'data' => [
                    'token_id' => $token->accessToken->id,
                    'name' => $request->input('name'),
                    'scopes' => $request->scopes(),
                    'expires_at' => $token->accessToken->expires_at,
                ],
            ],
            message: 'API token created.'
        );

        return redirect()
            ->route('user.settings')
            ->with('alert-message', 'API token created. Copy it now because it will only be shown once.')
            ->with('alert-type', 'success')
            ->with('api-token', $token->plainTextToken);
    }

    public function regenerateApiToken(StoreApiTokenRequest $request, int $tokenId): RedirectResponse
    {
        $user = Auth::user();

        $token = $user->tokens()
            ->whereKey($tokenId)
            ->firstOrFail();

        $scopes = (array) $token->abilities;

        $token->delete();

        $newToken = $user->createToken(
            $request->input('name'),
            $scopes,
            $this->prepareTokenExpiration($request)
        );

        $this->auditLogger->success(
            category: 'account',
            action: 'api_token_regenerated',
            subject: $newToken->accessToken,
            context: [
                'data' => [
                    'previous_token_id' => $tokenId,
                    'token_id' => $newToken->accessToken->id,
                    'name' => $request->input('name'),
                    'expires_at' => $newToken->accessToken->expires_at,
                ],
            ],
            message: 'API token regenerated.'
        );

        return redirect()
            ->route('user.settings')
            ->with('alert-message', 'API token regenerated. Copy it now because it will only be shown once.')
            ->with('alert-type', 'success')
            ->with('api-token', $newToken->plainTextToken);
    }

    public function revokeApiToken(Request $request, int $tokenId): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password:web'],
        ]);

        $user = Auth::user();

        $token = $user->tokens()
            ->whereKey($tokenId)
            ->firstOrFail();

        $token->delete();

        $this->auditLogger->success(
            category: 'account',
            action: 'api_token_revoked',
            subject: $token,
            context: [
                'data' => [
                    'token_id' => $tokenId,
                    'name' => $token->name,
                    'expires_at' => $token->expires_at,
                ],
            ],
            message: 'API token revoked.'
        );

        return redirect()
            ->route('user.settings')
            ->with('alert-message', 'API token revoked.')
            ->with('alert-type', 'success');
    }

    public function dashboard(
        NationDashboardService $dashboardService,
        MemberFinanceSummaryService $financeSummaryService,
        MemberDashboardAttentionService $attentionService,
        MemberInactivityExceptionEvaluator $exceptionEvaluator,
    ): View {
        $nation = Auth::user()->nation;
        $dashboardData = $dashboardService->getDashboardData($nation);

        return view('user.dashboard', array_merge(
            ['nation' => $nation],
            $dashboardData,
            $financeSummaryService->forNation($nation),
            $attentionService->forNation($nation, $dashboardData),
            ['memberInactivityExceptionEffects' => $exceptionEvaluator->memberVisibleEffectsForNation($nation)],
        ));
    }

    private function prepareTokenExpiration(StoreApiTokenRequest $request): ?Carbon
    {
        if (! $request->filled('expires_at')) {
            return null;
        }

        return Carbon::parse($request->input('expires_at'))->endOfDay();
    }
}
