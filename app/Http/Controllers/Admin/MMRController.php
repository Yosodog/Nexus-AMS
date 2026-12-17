<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkEditMMRTiersRequest;
use App\Http\Requests\Admin\StoreMMRTierRangeRequest;
use App\Http\Requests\Admin\UpdateAllMMRTiersRequest;
use App\Http\Requests\Admin\UpdateMMRAssistantSettingsRequest;
use App\Models\MMRSetting;
use App\Models\MMRTier;
use App\Models\Nation;
use App\Services\AllianceMembershipService;
use App\Services\AuditLogger;
use App\Services\MMRService;
use App\Services\SettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MMRController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Display the MMR index page.
     *
     * Authorizes the user to view the MMR page, retrieves MMR tiers
     * ordered by city count, fetches all nations with their latest
     * sign-in details, and evaluates each nation's MMR based on the
     * associated sign-in data.
     *
     * @param  MMRService  $service  The service used to evaluate nations' MMR.
     * @return View The
     *
     * @throws AuthorizationException
     */
    public function index(MMRService $service, AllianceMembershipService $membershipService): View
    {
        $this->authorize('view-mmr');

        $tiers = MMRTier::orderBy('city_count')->get();
        $weights = $service->getResourceWeights();

        $nations = Nation::with('latestSignIn')
            ->whereIn('alliance_id', $membershipService->getAllianceIds())
            ->get()
            ->filter(fn ($nation) => $nation->latestSignIn); // filter out those missing sign-ins

        $evaluations = $nations->mapWithKeys(function ($nation) use ($service) {
            return [$nation->id => $service->evaluate($nation, $nation->latestSignIn)];
        });

        return view('admin.mmr.index', compact('tiers', 'nations', 'evaluations', 'weights'));
    }

    /**
     * @throws AuthorizationException
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('manage-mmr');

        $validated = $request->validate([
            'city_count' => 'required|integer|min:1|unique:mmr_tiers,city_count',
        ]);

        $tier = MMRTier::create(
            array_merge(
                ['city_count' => $validated['city_count']],
                array_fill_keys([
                    'money',
                    'steel',
                    'aluminum',
                    'munitions',
                    'uranium',
                    'food',
                    'gasoline',
                    'barracks',
                    'factories',
                    'hangars',
                    'drydocks',
                    'missiles',
                    'nukes',
                    'spies',
                ], 0)
            )
        );

        return redirect()->route('admin.mmr.index')->with([
            'alert-message' => "Tier for {$validated['city_count']} cities created.",
            'alert-type' => 'success',
        ]);
    }

    /**
     * Create one tier for every city count in a range that does not have one yet.
     */
    public function storeRange(StoreMMRTierRangeRequest $request): RedirectResponse
    {
        $cityFrom = $request->integer('city_from');
        $cityTo = $request->integer('city_to');
        $values = $request->tierValues();

        try {
            [$created, $skipped] = DB::transaction(function () use ($cityFrom, $cityTo, $values): array {
                $skipped = MMRTier::query()
                    ->whereBetween('city_count', [$cityFrom, $cityTo])
                    ->orderBy('city_count')
                    ->pluck('city_count')
                    ->map(fn (mixed $cityCount): int => (int) $cityCount)
                    ->all();
                $created = array_values(array_diff(range($cityFrom, $cityTo), $skipped));

                foreach ($created as $cityCount) {
                    MMRTier::query()->create(['city_count' => $cityCount, ...$values]);
                }

                return [$created, $skipped];
            });
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('admin.mmr.index')->withInput()->withErrors([
                'city_from' => 'Another admin just added a tier in this range. Nothing was created, so try again.',
            ]);
        }

        if ($created === []) {
            return redirect()->route('admin.mmr.index')->with([
                'alert-message' => 'No tiers were created. Every city count in that range already has one.',
                'alert-type' => 'error',
            ]);
        }

        $this->auditLogger->success(
            category: 'settings',
            action: 'mmr_tiers_created',
            context: [
                'data' => [
                    'city_counts' => $created,
                    'values' => $values,
                ],
            ],
            message: 'MMR tiers created.'
        );

        $message = trans_choice('{1} :count tier created.|[2,*] :count tiers created.', count($created));

        if ($skipped !== []) {
            $message .= ' Skipped city counts that already have one: '.implode(', ', $skipped).'.';
        }

        return redirect()->route('admin.mmr.index')->with([
            'alert-message' => $message,
            'alert-type' => 'success',
        ]);
    }

    /**
     * Deletes the specified MMR tier after ensuring authorization,
     * while protecting Tier 0 from being deleted. Provides feedback on
     * the operation's outcome.
     *
     * @return RedirectResponse Redirect response to the MMR index route with an alert message.
     *
     * @throws AuthorizationException
     */
    public function destroy(Request $request): RedirectResponse
    {
        $this->authorize('manage-mmr');

        $tier = MMRTier::find((int) $request->input('tier_id'));

        if (! $tier || $tier->city_count === 0) {
            return redirect()->route('admin.mmr.index')->with([
                'alert-message' => 'Invalid or protected tier.',
                'alert-type' => 'error',
            ]);
        }

        $tier->delete();

        return redirect()->route('admin.mmr.index')->with([
            'alert-message' => 'Tier deleted.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * Updates all tiers' fields in bulk, skipping Tier 0 and any missing tiers.
     *
     * Authorizes the user, validates incoming data, and iterates through each
     * tier to update its fields. Each field is validated to ensure it meets
     * the required criteria before updating the tier.
     *
     * @return RedirectResponse A redirect response indicating the result of the operation.
     */
    public function updateAll(UpdateAllMMRTiersRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated): void {
            foreach ($validated['tiers'] as $id => $data) {
                $tier = MMRTier::query()->findOrFail((int) $id);
                $update = [];

                foreach (UpdateAllMMRTiersRequest::FIELDS as $field) {
                    $update[$field] = (int) ($data[$field] ?? 0);
                }

                $tier->update($update);
            }
        });

        return redirect()->route('admin.mmr.index')->with([
            'alert-message' => 'All tiers updated.',
            'alert-type' => 'success',
        ]);
    }

    public function bulkEditResources(BulkEditMMRTiersRequest $request, MMRService $service): RedirectResponse
    {
        $resourceFields = $service->getResourceFields();
        $readinessFields = [
            'barracks',
            'factories',
            'hangars',
            'drydocks',
            'missiles',
            'nukes',
            'spies',
        ];
        $allFields = array_merge($resourceFields, $readinessFields);
        $updates = [];

        foreach ($allFields as $field) {
            $value = $request->input("resources.$field");

            if ($value !== null && $value !== '') {
                $updates[$field] = (int) $value;
            }
        }

        if (empty($updates)) {
            return redirect()->route('admin.mmr.index')->with([
                'alert-message' => 'Provide at least one resource value to apply.',
                'alert-type' => 'error',
            ]);
        }

        $tierIds = $request->input('tier_ids', []);

        MMRTier::query()
            ->whereIn('id', $tierIds)
            ->update($updates);

        return redirect()->route('admin.mmr.index')->with([
            'alert-message' => 'Selected tiers updated.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function updateAssistantSettings(UpdateMMRAssistantSettingsRequest $request): RedirectResponse
    {
        $this->authorize('manage-mmr');

        $validated = $request->validated();
        $resourceSettings = $validated['resources'] ?? [];
        $previousEnabled = SettingService::getMMRAssistantEnabled();
        $previousSettings = MMRSetting::query()->get()->keyBy('resource');

        SettingService::setMMRAssistantEnabled((bool) ($validated['enabled'] ?? false));

        foreach ($resourceSettings as $resource => $data) {
            MMRSetting::updateOrCreate(
                ['resource' => $resource],
                [
                    'enabled' => isset($data['enabled']),
                    'surcharge_pct' => MMRSetting::normalizeSurchargePercentage((float) ($data['surcharge_pct'] ?? 0)),
                ]
            );
        }

        $changes = [
            'mmr_assistant_enabled' => [
                'from' => $previousEnabled,
                'to' => (bool) ($validated['enabled'] ?? false),
            ],
            'resources' => collect($resourceSettings)
                ->mapWithKeys(function ($data, $resource) use ($previousSettings) {
                    $previous = $previousSettings[$resource] ?? null;
                    $surchargePercentage = MMRSetting::normalizeSurchargePercentage((float) ($data['surcharge_pct'] ?? 0));

                    return [
                        $resource => [
                            'from' => $previous ? [
                                'enabled' => (bool) $previous->enabled,
                                'surcharge_pct' => (float) $previous->surcharge_pct,
                            ] : null,
                            'to' => [
                                'enabled' => isset($data['enabled']),
                                'surcharge_pct' => $surchargePercentage,
                            ],
                        ],
                    ];
                })
                ->all(),
        ];

        $this->auditLogger->success(
            category: 'settings',
            action: 'mmr_assistant_settings_updated',
            context: [
                'changes' => $changes,
            ],
            message: 'MMR assistant settings updated.'
        );

        return redirect()->route('admin.mmr.index')->with([
            'alert-message' => 'MMR Assistant settings updated.',
            'alert-type' => 'success',
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function updateWeights(Request $request, MMRService $service): RedirectResponse
    {
        $this->authorize('manage-mmr');

        $previousWeights = SettingService::getMMRResourceWeights();
        $weights = [];

        foreach ($service->getResourceFields() as $resource) {
            $value = $request->input("weights.{$resource}");

            if (! is_numeric($value) || $value < 0) {
                return back()
                    ->withInput()
                    ->withErrors(["weights.{$resource}" => 'Weight must be a non-negative number.']);
            }

            $weights[$resource] = round((float) $value, 2);
        }

        $total = array_sum($weights);

        if (abs($total - 100) > 0.01) {
            return back()
                ->withInput()
                ->withErrors(['weights' => 'Weights must add up to 100%. Current total: '.number_format($total, 2).'%.']);
        }

        SettingService::setMMRResourceWeights($weights);

        $this->auditLogger->success(
            category: 'settings',
            action: 'mmr_resource_weights_updated',
            context: [
                'changes' => [
                    'weights' => [
                        'from' => $previousWeights,
                        'to' => $weights,
                    ],
                ],
            ],
            message: 'MMR resource weights updated.'
        );

        return redirect()->route('admin.mmr.index')->with([
            'alert-message' => 'Resource weightings updated.',
            'alert-type' => 'success',
        ]);
    }
}
