<?php

namespace App\Services;

use App\Enums\DiscordQueueStatus;
use App\Models\BeigeAlertAlliance;
use App\Models\DiscordQueue;
use App\Models\Nation;
use App\Notifications\BeigeEarlyExitDiscordNotification;
use App\Notifications\BeigeTurnWindowDiscordNotification;
use App\Notifications\Channels\DiscordQueueChannel;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class BeigeAlertService
{
    /**
     * @return EloquentCollection<int, Nation>
     */
    public function getNationsLeavingBeigeNextTurn(): EloquentCollection
    {
        $trackedAllianceIds = BeigeAlertAlliance::query()->pluck('alliance_id');

        if ($trackedAllianceIds->isEmpty()) {
            return new EloquentCollection;
        }

        return Nation::query()
            ->whereIn('alliance_id', $trackedAllianceIds)
            ->where('beige_turns', 1)
            ->with(['alliance', 'military'])
            ->orderByDesc('score')
            ->get();
    }

    /**
     * Everything the staff beige alerts page shows: the alert settings, the tracked alliances
     * with their beige counts, and every tracked nation that is currently in beige.
     *
     * @return array{
     *     enabled: bool,
     *     channelId: string,
     *     trackedAlliances: EloquentCollection<int, BeigeAlertAlliance>,
     *     beigeCounts: Collection<array-key, mixed>,
     *     nextTurnCounts: Collection<array-key, mixed>,
     *     beigeNations: Collection<int, Nation>,
     *     totalBeigeNations: int,
     *     nextTurnLeavers: int,
     *     avgScore: float,
     *     serverNow: CarbonImmutable,
     *     nextTurnChangeAt: CarbonImmutable,
     *     beigeTurnsBreakdown: Collection<array-key, int>
     * }
     */
    public function staffOverview(): array
    {
        $trackedAlliances = BeigeAlertAlliance::query()
            ->with('alliance')
            ->orderBy('alliance_id')
            ->get();

        $trackedAllianceIds = $trackedAlliances->pluck('alliance_id');
        $beigeCounts = collect();
        $nextTurnCounts = collect();

        $beigeNations = collect();
        $beigeTurnsBreakdown = collect();

        if ($trackedAllianceIds->isNotEmpty()) {
            $beigeCounts = Nation::query()
                ->selectRaw('alliance_id, COUNT(*) as aggregate')
                ->whereIn('alliance_id', $trackedAllianceIds)
                ->where('beige_turns', '>', 0)
                ->groupBy('alliance_id')
                ->pluck('aggregate', 'alliance_id');

            $nextTurnCounts = Nation::query()
                ->selectRaw('alliance_id, COUNT(*) as aggregate')
                ->whereIn('alliance_id', $trackedAllianceIds)
                ->where('beige_turns', 1)
                ->groupBy('alliance_id')
                ->pluck('aggregate', 'alliance_id');

            $beigeNations = Nation::query()
                ->whereIn('alliance_id', $trackedAllianceIds)
                ->where('beige_turns', '>', 0)
                ->with(['alliance', 'military'])
                ->orderBy('beige_turns')
                ->orderByDesc('score')
                ->get();

            $beigeTurnsBreakdown = $beigeNations
                ->groupBy('beige_turns')
                ->map(fn ($nations) => $nations->count())
                ->sortKeys();
        }

        $totalBeigeNations = (int) $beigeNations->count();
        $nextTurnLeavers = (int) $beigeNations->where('beige_turns', 1)->count();
        $avgScore = $totalBeigeNations > 0
            ? round((float) $beigeNations->avg('score'), 2)
            : 0.0;
        $serverNow = CarbonImmutable::now();
        $nextTurnChangeAt = $this->nextTurnChangeAt($serverNow);

        return [
            'enabled' => SettingService::isBeigeAlertsEnabled(),
            'channelId' => SettingService::getBeigeAlertsDiscordChannelId(),
            'trackedAlliances' => $trackedAlliances,
            'beigeCounts' => $beigeCounts,
            'nextTurnCounts' => $nextTurnCounts,
            'beigeNations' => $beigeNations,
            'totalBeigeNations' => $totalBeigeNations,
            'nextTurnLeavers' => $nextTurnLeavers,
            'avgScore' => $avgScore,
            'serverNow' => $serverNow,
            'nextTurnChangeAt' => $nextTurnChangeAt,
            'beigeTurnsBreakdown' => $beigeTurnsBreakdown,
        ];
    }

    /**
     * Start tracking an alliance for beige alerts.
     */
    public function trackAlliance(int $allianceId): BeigeAlertAlliance
    {
        $trackedAlliance = BeigeAlertAlliance::query()->create(['alliance_id' => $allianceId]);

        app(AuditLogger::class)->success(
            category: 'settings',
            action: 'beige_alert_alliance_added',
            context: [
                'data' => [
                    'alliance_id' => $allianceId,
                ],
            ],
            message: 'Alliance added to beige alerts.'
        );

        return $trackedAlliance;
    }

    /**
     * Stop tracking an alliance for beige alerts.
     */
    public function untrackAlliance(BeigeAlertAlliance $beigeAlertAlliance): void
    {
        $allianceId = (int) $beigeAlertAlliance->alliance_id;
        $beigeAlertAlliance->delete();

        app(AuditLogger::class)->success(
            category: 'settings',
            action: 'beige_alert_alliance_removed',
            context: [
                'data' => [
                    'alliance_id' => $allianceId,
                ],
            ],
            message: 'Alliance removed from beige alerts.'
        );
    }

    public function dispatchTurnWindowAlert(string $window, ?CarbonInterface $dispatchedAt = null): void
    {
        $channelId = SettingService::getBeigeAlertsDiscordChannelId();

        if (! SettingService::isBeigeAlertsEnabled() || $channelId === '') {
            return;
        }

        $nations = $this->getNationsLeavingBeigeNextTurn();

        if ($nations->isEmpty()) {
            return;
        }

        $dispatchedAt = $dispatchedAt ?? now();
        $turnChangeAt = $this->nextTurnChangeAt($dispatchedAt);

        try {
            Notification::route(DiscordQueueChannel::class, 'discord-bot')
                ->notify(new BeigeTurnWindowDiscordNotification(
                    channelId: $channelId,
                    window: $window,
                    turnChangeAt: $turnChangeAt,
                    nations: $nations
                ));
        } catch (Throwable $exception) {
            Log::error('Failed to queue beige turn-window Discord alert', [
                'window' => $window,
                'nation_count' => $nations->count(),
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function maybeDispatchEarlyExitAlert(
        int $nationId,
        ?int $allianceId,
        int $previousBeigeTurns,
        int $currentBeigeTurns,
        ?CarbonInterface $detectedAt = null
    ): void {
        if ($currentBeigeTurns !== 0 || $previousBeigeTurns <= 1) {
            return;
        }

        if (! SettingService::isBeigeAlertsEnabled()) {
            return;
        }

        $channelId = SettingService::getBeigeAlertsDiscordChannelId();

        if ($channelId === '') {
            return;
        }

        $detectedAt = $detectedAt ?? now();

        if ($this->isWithinTurnChangeBuffer($detectedAt, 5)) {
            return;
        }

        if (! BeigeAlertAlliance::query()->where('alliance_id', $allianceId)->exists()) {
            return;
        }

        if ($this->hasRecentEarlyExitAlert($nationId)) {
            return;
        }

        $nation = Nation::query()
            ->with(['alliance', 'military'])
            ->find($nationId);

        if (! $nation) {
            return;
        }

        try {
            Notification::route(DiscordQueueChannel::class, 'discord-bot')
                ->notify(new BeigeEarlyExitDiscordNotification(
                    channelId: $channelId,
                    nation: $nation,
                    previousBeigeTurns: $previousBeigeTurns,
                    detectedAt: CarbonImmutable::instance($detectedAt)
                ));
        } catch (Throwable $exception) {
            Log::error('Failed to queue beige early-exit Discord alert', [
                'nation_id' => $nationId,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function isWithinTurnChangeBuffer(CarbonInterface $time, int $minutes): bool
    {
        $pointInTime = CarbonImmutable::instance($time)->seconds(0);
        $nextTurnChange = $this->nextTurnChangeAt($pointInTime);
        $previousTurnChange = $nextTurnChange->subHours(2);
        $limitSeconds = $minutes * 60;

        return abs($pointInTime->diffInSeconds($nextTurnChange, false)) <= $limitSeconds
            || abs($pointInTime->diffInSeconds($previousTurnChange, false)) <= $limitSeconds;
    }

    public function nextTurnChangeAt(CarbonInterface $time): CarbonImmutable
    {
        $pointInTime = CarbonImmutable::instance($time)->seconds(0);
        $candidate = $pointInTime->startOfHour();

        if ($candidate->hour % 2 !== 0) {
            $candidate = $candidate->addHour();
        }

        if ($candidate->lessThanOrEqualTo($pointInTime)) {
            $candidate = $candidate->addHours(2);
        }

        return $candidate;
    }

    protected function hasRecentEarlyExitAlert(int $nationId): bool
    {
        return DiscordQueue::query()
            ->where('action', 'BEIGE_ALERT')
            ->where('status', DiscordQueueStatus::Pending)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->whereJsonContains('payload->event_type', 'early_exit')
            ->whereJsonContains('payload->nation->id', $nationId)
            ->exists();
    }
}
