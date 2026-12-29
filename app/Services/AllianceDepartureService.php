<?php

namespace App\Services;

use App\DataTransferObjects\GrantRepayments\FormerMemberDebt;
use App\Enums\DepartureDetection;
use App\Enums\DiscordQueueAction;
use App\Enums\DiscordQueueLane;
use App\Models\Account;
use App\Models\Alliance;
use App\Models\DiscordQueue;
use App\Models\Nation;
use App\Notifications\AllianceDepartureDiscordNotification;
use App\Notifications\Channels\DiscordQueueChannel;
use App\Services\Discord\DiscordQueueService;
use App\Services\GrantRepayments\FormerMemberDebtReport;
use App\Services\GrantRepayments\GrantRepaymentRecorder;
use App\Services\GrantRepayments\GrantStayPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Everything Nexus does when a member leaves: close their access, flag grants they have to pay
 * back, and tell staff on Discord. The alliance-change listener and the scheduled check share it.
 */
class AllianceDepartureService
{
    public function __construct(
        private readonly DiscordQueueService $discordQueueService,
        private readonly GrantRepaymentRecorder $repaymentRecorder,
        private readonly GrantStayPolicy $stayPolicy,
        private readonly FormerMemberDebtReport $debtReport,
    ) {}

    /**
     * @param  int|null  $previousAllianceId  Null when the scheduled check found the departure and nobody saw where they left from.
     *
     * @throws Throwable when the scheduled check cannot store its flags; the next run tries again.
     */
    public function process(Nation $nation, ?int $previousAllianceId, DepartureDetection $detectedBy): void
    {
        $nation->loadMissing([
            'alliance',
            'accountProfile',
            'user.discordAccounts',
        ]);

        $this->cleanupNexusAccess($nation);
        $this->queueDiscordRoleRemoval($nation);

        try {
            $this->repaymentRecorder->flagDeparture($nation, $detectedBy);
        } catch (Throwable $exception) {
            if ($detectedBy === DepartureDetection::ScheduledCheck) {
                throw $exception;
            }

            Log::error('Failed to flag grants for repayment after an alliance departure', [
                'nation_id' => $nation->id,
                'message' => $exception->getMessage(),
            ]);
        }

        $this->sendAlert($nation, $previousAllianceId, $detectedBy);
    }

    private function sendAlert(Nation $nation, ?int $previousAllianceId, DepartureDetection $detectedBy): void
    {
        $channelId = SettingService::getDiscordAllianceDepartureChannelId();

        if (! SettingService::isDiscordAllianceDepartureEnabled() || $channelId === '') {
            Log::notice('Alliance departure alert skipped: channel not configured', [
                'nation_id' => $nation->id,
                'old_alliance_id' => $previousAllianceId,
            ]);

            return;
        }

        $lockKey = $this->departureLockKey($nation->id, $previousAllianceId);
        $lockAcquired = Cache::lock($lockKey, 30)->get(function () use (
            $nation,
            $previousAllianceId,
            $detectedBy,
            $channelId
        ): bool {
            if ($this->hasRecentQueuedDeparture($nation->id, $previousAllianceId)) {
                Log::info('Alliance departure alert skipped due to recent queued job', [
                    'nation_id' => $nation->id,
                    'old_alliance_id' => $previousAllianceId,
                ]);

                return true;
            }

            try {
                Notification::route(DiscordQueueChannel::class, 'discord-bot')
                    ->notify(new AllianceDepartureDiscordNotification(
                        nation: $nation,
                        previousAlliance: $previousAllianceId ? Alliance::find($previousAllianceId) : null,
                        channelId: $channelId,
                        detectedBy: $detectedBy,
                        debt: $this->debtFor($nation),
                        includesGrants: $this->stayPolicy->requiredPrograms() !== [],
                    ));
            } catch (Throwable $exception) {
                Log::error('Failed to queue alliance departure Discord alert', [
                    'nation_id' => $nation->id,
                    'old_alliance_id' => $previousAllianceId,
                    'message' => $exception->getMessage(),
                ]);
            }

            return true;
        });

        if (! $lockAcquired) {
            Log::info('Alliance departure alert skipped due to overlapping lock', [
                'nation_id' => $nation->id,
                'old_alliance_id' => $previousAllianceId,
                'lock_key' => $lockKey,
            ]);
        }
    }

    /**
     * The alert still has to go out when the debt lookup fails.
     */
    private function debtFor(Nation $nation): ?FormerMemberDebt
    {
        try {
            return $this->debtReport->forNation($nation);
        } catch (Throwable $exception) {
            Log::error('Failed to load what a departed member owes for the Discord alert', [
                'nation_id' => $nation->id,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function hasRecentQueuedDeparture(int $nationId, ?int $previousAllianceId): bool
    {
        return DiscordQueue::query()
            ->where('action', DiscordQueueAction::AllianceDeparture->value)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->whereJsonContains('payload->nation->id', $nationId)
            ->when($previousAllianceId, fn ($query) => $query
                ->whereJsonContains('payload->previous_alliance->id', $previousAllianceId))
            ->exists();
    }

    private function departureLockKey(int $nationId, ?int $previousAllianceId): string
    {
        return "discord:alliance-departure:{$nationId}:".($previousAllianceId ?? 'unknown');
    }

    private function cleanupNexusAccess(Nation $nation): void
    {
        DB::transaction(function () use ($nation) {
            Account::query()
                ->where('nation_id', $nation->id)
                ->where('frozen', false)
                ->update(['frozen' => true]);

            $user = $nation->user;

            if (! $user) {
                return;
            }

            $user->is_admin = false;
            $user->disabled = true;
            $user->save();

            $user->roles()->sync([]);
        });
    }

    private function queueDiscordRoleRemoval(Nation $nation): void
    {
        $discordId = $this->resolveDiscordId($nation);

        if (! $discordId) {
            Log::info('Alliance departure role removal skipped: missing Discord ID', [
                'nation_id' => $nation->id,
                'user_id' => $nation->user?->id,
            ]);

            return;
        }

        $this->discordQueueService->enqueue(
            action: DiscordQueueAction::AllianceRoleRemoval,
            payload: [
                'discord_id' => $discordId,
                'nation_id' => $nation->id,
                'left_at' => now()->toIso8601String(),
            ],
            lane: DiscordQueueLane::SideEffects,
        );
    }

    private function resolveDiscordId(Nation $nation): ?string
    {
        return collect([
            $nation->user?->activeDiscordAccount()?->discord_id,
            $nation->accountProfile?->discord_id,
            $nation->discord_id,
        ])->first(fn (mixed $discordId): bool => is_string($discordId) && $discordId !== '');
    }
}
