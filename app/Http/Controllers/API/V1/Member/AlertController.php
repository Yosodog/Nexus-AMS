<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Enums\AlertSubscriptionType;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Alerts\UpdateAlertSubscriptionStatusRequest;
use App\Http\Requests\API\V1\Member\StoreAlertRequest;
use App\Http\Resources\API\V1\Member\AlertSubscriptionResource;
use App\Http\Resources\API\V1\Member\AlertTestResultResource;
use App\Http\Resources\Discord\AlertActivityResource as AlertEventLabels;
use App\Models\AlertOccurrence;
use App\Models\AlertSubscription;
use App\Models\User;
use App\Services\Alerts\AlertSubscriptionEventMap;
use App\Services\Alerts\AlertSubscriptionService;
use App\Services\Alerts\AlertTestRateLimiter;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

class AlertController extends ApiController
{
    public function __construct(
        private readonly AlertSubscriptionService $alerts,
        private readonly AlertTestRateLimiter $testLimiter,
    ) {}

    /**
     * The caller's alerts, newest first, plus the options a new alert can use.
     */
    public function index(Request $request, AlertSubscriptionEventMap $eventMap): AnonymousResourceCollection
    {
        $user = $this->apiUser($request);
        $this->alerts->authorize($user);

        $subscriptions = AlertSubscription::query()
            ->whereBelongsTo($user)
            ->latest('id')
            ->paginate($this->perPage($request));

        return AlertSubscriptionResource::collection($subscriptions)->additional(['meta' => [
            'max_active_alerts' => AlertSubscriptionService::MAX_ACTIVE_PER_USER,
            'options' => [
                'nation_events' => $this->eventOptions(AlertSubscriptionType::Nation, $eventMap),
                'alliance_events' => $this->eventOptions(AlertSubscriptionType::Alliance, $eventMap),
                'market_resources' => array_keys(AlertSubscriptionType::resources()),
            ],
        ]]);
    }

    public function store(StoreAlertRequest $request): JsonResponse
    {
        $subscription = $this->alerts->createForUser($this->apiUser($request), $request->validated());

        return (new AlertSubscriptionResource($subscription))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(StoreAlertRequest $request, AlertSubscription $alertSubscription): AlertSubscriptionResource
    {
        $user = $this->apiUser($request);

        return new AlertSubscriptionResource($this->forOwnAlert(
            $user,
            fn (): AlertSubscription => $this->alerts->updateForUser($user, $alertSubscription, $request->validated()),
        ));
    }

    public function updateStatus(
        UpdateAlertSubscriptionStatusRequest $request,
        AlertSubscription $alertSubscription,
    ): AlertSubscriptionResource {
        $user = $this->apiUser($request);

        return new AlertSubscriptionResource($this->forOwnAlert(
            $user,
            fn (): AlertSubscription => $this->alerts->setActive($user, $alertSubscription, $request->boolean('is_active')),
        ));
    }

    public function destroy(Request $request, AlertSubscription $alertSubscription): JsonResponse
    {
        $user = $this->apiUser($request);
        $this->forOwnAlert($user, fn () => $this->alerts->delete($user, $alertSubscription));

        return $this->ok(['deleted' => true]);
    }

    /**
     * Send the caller a test of one of their saved alerts.
     */
    public function test(Request $request, AlertSubscription $alertSubscription): JsonResponse
    {
        $user = $this->apiUser($request);

        if (($limited = $this->testRateLimited($user)) !== null) {
            return $limited;
        }

        return $this->testResult($request, $this->forOwnAlert(
            $user,
            fn (): AlertOccurrence => $this->alerts->test($user, $alertSubscription),
        ));
    }

    /**
     * Describe what a draft alert would watch without saving or sending anything.
     */
    public function preview(StoreAlertRequest $request): JsonResponse
    {
        $preview = $this->alerts->previewForUser($this->apiUser($request), $request->validated());

        return $this->ok(Arr::only($preview, [
            'name',
            'type',
            'type_label',
            'target_id',
            'events',
            'condition',
            'cooldown_minutes',
            'rearm_percent',
            'expires_at',
            'can_save',
            'delivery',
        ]));
    }

    /**
     * Send the caller a test of a draft alert without saving it.
     */
    public function testDraft(StoreAlertRequest $request): JsonResponse
    {
        $user = $this->apiUser($request);
        $this->alerts->authorize($user);

        if (($limited = $this->testRateLimited($user)) !== null) {
            return $limited;
        }

        return $this->testResult($request, $this->alerts->testDraft($user, $request->validated()));
    }

    /**
     * Run an action on one alert. A caller who may not use alerts at all is refused (403);
     * an eligible member acting on an alert that is not theirs is told it does not exist (404),
     * which is the only reason the service refuses an eligible member.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    private function forOwnAlert(User $user, Closure $action): mixed
    {
        $this->alerts->authorize($user);

        try {
            return $action();
        } catch (AuthorizationException) {
            abort(Response::HTTP_NOT_FOUND, 'Alert not found.');
        }
    }

    private function testResult(Request $request, AlertOccurrence $occurrence): JsonResponse
    {
        return $this->ok((new AlertTestResultResource($occurrence))->resolve($request));
    }

    private function testRateLimited(User $user): ?JsonResponse
    {
        if ($this->testLimiter->attempt($user)) {
            return null;
        }

        $retryAfter = $this->testLimiter->retryAfterSeconds($user);

        return $this->fail(
            'Too many alert tests. Wait a minute and try again.',
            'rate_limited',
            Response::HTTP_TOO_MANY_REQUESTS,
            ['retry_after_seconds' => $retryAfter],
        )->header('Retry-After', (string) $retryAfter);
    }

    /**
     * The events a nation or alliance alert can watch, as the stable keys alerts are stored with.
     *
     * @return list<array{key: string, label: string}>
     */
    private function eventOptions(AlertSubscriptionType $type, AlertSubscriptionEventMap $eventMap): array
    {
        return collect(array_keys($type->events()))
            ->flatMap(fn (string $alias): array => $eventMap->eventKeys($type, ['events' => [$alias]]))
            ->map(fn (string $key): array => ['key' => $key, 'label' => AlertEventLabels::eventLabel($key)])
            ->values()
            ->all();
    }
}
