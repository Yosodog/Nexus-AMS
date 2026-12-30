<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GrantRepaymentProgram;
use App\Http\Requests\Admin\BulkUpdateCityGrantsRequest;
use App\Http\Requests\Admin\SendCityGrantReminderRequest;
use App\Http\Requests\Admin\StoreCityGrantRangeRequest;
use App\Http\Requests\Admin\StoreCityGrantRequest;
use App\Http\Requests\Admin\UpdateCityGrantRequest;
use App\Jobs\SendCityGrantRemindersJob;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Services\CityCostService;
use App\Services\CityGrantProgramService;
use App\Services\CityGrantService;
use App\Services\CityGrantTierService;
use App\Services\GrantRepayments\GrantStayPolicy;
use App\Services\GrantRequirementService;
use App\Services\SettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class CityGrantController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly GrantRequirementService $grantRequirementService,
        private readonly GrantStayPolicy $stayPolicy,
        private readonly CityGrantTierService $cityGrantTierService,
        private readonly CityGrantProgramService $cityGrantPrograms,
    ) {}

    /**
     * @return Factory|View|Application|object
     *
     * @throws AuthorizationException
     */
    public function cityGrants(): View
    {
        $this->authorize('view-city-grants');

        $pendingRequests = CityGrantRequest::query()
            ->with('nation')
            ->where('status', 'pending')
            ->get();
        $grants = CityGrant::orderBy('city_number')->get()
            ->each(fn (CityGrant $grant): CityGrant => $this->cityGrantPrograms->inspectForStaff($grant));
        $cityCostService = app(CityCostService::class);
        $grantAmounts = $grants->mapWithKeys(
            fn (CityGrant $grant) => [$grant->id => $cityCostService->calculateGrantAmount($grant)]
        );

        // Statistics for info boxes
        $totalApproved = CityGrantRequest::where('status', 'approved')->count();
        $totalDenied = CityGrantRequest::where('status', 'denied')->count();
        $pendingCount = $pendingRequests->count();
        $pendingCountsByCity = $pendingRequests->countBy('city_number');
        $totalFundsDistributed = CityGrantRequest::where('status', 'approved')->sum('grant_amount');
        $grantApprovalsEnabled = SettingService::isGrantApprovalsEnabled();

        return view(
            'admin.grants.cities',
            compact(
                'pendingRequests',
                'grants',
                'grantAmounts',
                'totalApproved',
                'totalDenied',
                'pendingCount',
                'pendingCountsByCity',
                'totalFundsDistributed',
                'grantApprovalsEnabled'
            )
        )->with([
            'grantRequirementBuilderConfig' => $this->grantRequirementService->getBuilderConfig(),
            'repaymentRequired' => $this->stayPolicy->isRequired(GrantRepaymentProgram::CityGrant),
            'repaymentDays' => $this->stayPolicy->days(GrantRepaymentProgram::CityGrant),
        ]);
    }

    /**
     * Approve a pending city grant request.
     *
     * @throws AuthorizationException
     */
    public function approveCityGrant(CityGrantRequest $grantRequest): RedirectResponse
    {
        $this->authorize('manage-city-grants');

        if ($grantRequest->status != 'pending') {
            return redirect()->back()->with([
                'alert-message' => 'Grant is not pending.',
                'alert-type' => 'error',
            ]);
        }

        // Call service to approve grant
        try {
            CityGrantService::approveGrant($grantRequest);
        } catch (ValidationException $exception) {
            $details = collect($exception->errors())->flatten()->implode(' ');

            return redirect()->back()->with([
                'alert-message' => $details ?: 'Unable to approve this city grant request.',
                'alert-type' => 'error',
            ]);
        }

        return redirect()->back()->with([
            'alert-message' => "City Grant for City #{$grantRequest->city_number} approved and funds allocated.",
            'alert-type' => 'success',
        ]);
    }

    /**
     * Deny a pending city grant request.
     *
     * @throws AuthorizationException
     */
    public function denyCityGrant(CityGrantRequest $grantRequest): RedirectResponse
    {
        $this->authorize('manage-city-grants');

        if ($grantRequest->status !== 'pending') {
            return redirect()->back()->with([
                'alert-message' => 'Grant is not pending.',
                'alert-type' => 'error',
            ]);
        }

        try {
            CityGrantService::denyGrant($grantRequest);
        } catch (ValidationException $exception) {
            $details = collect($exception->errors())->flatten()->implode(' ');

            return redirect()->back()->with([
                'alert-message' => $details ?: 'Unable to deny this city grant request.',
                'alert-type' => 'error',
            ]);
        }

        return redirect()->back()->with([
            'alert-message' => "City Grant for City #{$grantRequest->city_number} has been denied.",
            'alert-type' => 'success',
        ]);
    }

    /**
     * @throws AuthorizationException
     */
    public function updateCityGrant(UpdateCityGrantRequest $request, CityGrant $city_grant): RedirectResponse
    {
        $this->cityGrantPrograms->update($city_grant, $request->validated());

        return redirect()->route('admin.grants.city')->with('alert-message', 'City grant updated successfully!')->with(
            'alert-type',
            'success'
        );
    }

    /**
     * @throws AuthorizationException
     */
    public function createCityGrant(StoreCityGrantRequest $request): RedirectResponse
    {
        $this->cityGrantPrograms->create($request->validated());

        return redirect()->route('admin.grants.city')->with('alert-message', 'City grant created successfully!')->with(
            'alert-type',
            'success'
        );
    }

    /**
     * Create one city grant for every city in a range that does not have one yet.
     */
    public function createCityGrantRange(StoreCityGrantRangeRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $result = $this->cityGrantTierService->createRange(
            (int) $validated['city_from'],
            (int) $validated['city_to'],
            [
                'grant_amount' => (int) $validated['grant_amount'],
                'enabled' => (bool) $validated['enabled'],
                'description' => $validated['description'] ?? '',
                'requirements' => $this->grantRequirementService->normalize($validated['requirements'] ?? null),
            ]
        );

        $createdCount = count($result['created']);
        $skippedCities = implode(', ', $result['skipped']);

        if ($createdCount === 0) {
            return redirect()->route('admin.grants.city')->with([
                'alert-message' => 'No city grants were created. Every city in that range already has one.',
                'alert-type' => 'error',
            ]);
        }

        $message = trans_choice('{1} :count city grant created.|[2,*] :count city grants created.', $createdCount);

        if ($skippedCities !== '') {
            $message .= " Skipped cities that already have one: {$skippedCities}.";
        }

        return redirect()->route('admin.grants.city')->with([
            'alert-message' => $message,
            'alert-type' => 'success',
        ]);
    }

    /**
     * Apply the chosen fields to every selected city grant.
     */
    public function bulkUpdateCityGrants(BulkUpdateCityGrantsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $attributes = collect($request->selectedFields())
            ->mapWithKeys(fn (string $field): array => [$field => match ($field) {
                'grant_amount' => (int) $validated['grant_amount'],
                'enabled' => (bool) $validated['enabled'],
                'description' => $validated['description'] ?? '',
                'requirements' => $this->grantRequirementService->normalize($validated['requirements'] ?? null),
            }])
            ->all();

        $updatedCount = $this->cityGrantTierService->updateMany(
            array_map(intval(...), $validated['grant_ids']),
            $attributes
        );

        return redirect()->route('admin.grants.city')->with([
            'alert-message' => $updatedCount === 0
                ? 'The selected city grants already had those values.'
                : trans_choice('{1} :count city grant updated.|[2,*] :count city grants updated.', $updatedCount),
            'alert-type' => 'success',
        ]);
    }

    public function sendReminders(SendCityGrantReminderRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $grantIds = array_values(array_unique($validated['grant_ids']));

        SendCityGrantRemindersJob::dispatch($grantIds, $validated['message']);

        return redirect()->route('admin.grants.city')->with([
            'alert-message' => 'City grant reminders have been queued for delivery.',
            'alert-type' => 'success',
        ]);
    }
}
