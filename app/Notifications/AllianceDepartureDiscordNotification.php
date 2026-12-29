<?php

namespace App\Notifications;

use App\DataTransferObjects\GrantRepayments\FormerMemberDebt;
use App\Enums\DepartureDetection;
use App\Enums\DiscordQueueLane;
use App\Models\Alliance;
use App\Models\GrantRepayment;
use App\Models\Loan;
use App\Models\Nation;
use App\Notifications\Channels\DiscordQueueChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AllianceDepartureDiscordNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Nation $nation,
        private readonly ?Alliance $previousAlliance,
        private readonly string $channelId,
        private readonly DepartureDetection $detectedBy = DepartureDetection::AllianceChange,
        private readonly ?FormerMemberDebt $debt = null,
        private readonly bool $includesGrants = false,
    ) {}

    /**
     * @return array<int, class-string<DiscordQueueChannel>>
     */
    public function via(object $notifiable): array
    {
        return [DiscordQueueChannel::class];
    }

    /**
     * @return array<int|string, mixed>
     */
    public function toDiscordBot(object $notifiable): array
    {
        return [
            'action' => 'ALLIANCE_DEPARTURE',
            'lane' => DiscordQueueLane::Alerts,
            'channel_id' => $this->channelId,
            'payload' => [
                'channel_id' => $this->channelId,
                'left_at' => now()->toIso8601String(),
                'nation' => $this->formatNation($this->nation),
                'previous_alliance' => $this->formatAlliance($this->previousAlliance),
                'new_alliance' => $this->formatAlliance($this->nation->alliance),
                'detected_by' => $this->detectedBy->value,
                'debts' => $this->formatDebts(),
            ],
        ];
    }

    /**
     * What the member still owes, or null when it could not be looked up. `grants` is null when
     * no grant program requires repayment, so the bot can leave that section out.
     *
     * @return array<string, mixed>|null
     */
    protected function formatDebts(): ?array
    {
        if ($this->debt === null) {
            return null;
        }

        return [
            'grants' => $this->includesGrants || $this->debt->repayments->isNotEmpty()
                ? $this->debt->repayments->map(fn (GrantRepayment $repayment): array => [
                    'program' => $repayment->program->value,
                    'label' => $repayment->label,
                    'amounts' => $repayment->amounts,
                    'granted_at' => $repayment->granted_at->toIso8601String(),
                    'stay_until' => $repayment->stay_until->toIso8601String(),
                ])->all()
                : null,
            'grant_total' => $this->debt->grantTotals(),
            'loans' => $this->debt->loans->map(fn (Loan $loan): array => [
                'id' => (int) $loan->getKey(),
                'balance' => FormerMemberDebt::loanBalance($loan),
                'status' => $loan->statusValue(),
            ])->all(),
            'loan_total' => $this->debt->loanTotal(),
            'review_url' => route('admin.grants.repayments'),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function formatNation(Nation $nation): array
    {
        return [
            'id' => $nation->id,
            'leader_name' => $nation->leader_name,
            'nation_name' => $nation->nation_name,
            'links' => [
                'nation' => $this->nationUrl($nation->id),
            ],
        ];
    }

    protected function formatAlliance(?Alliance $alliance): ?array
    {
        if (! $alliance) {
            return null;
        }

        return [
            'id' => $alliance->id,
            'name' => $alliance->name,
            'link' => $this->allianceUrl($alliance->id),
        ];
    }

    protected function nationUrl(int $nationId): string
    {
        return sprintf('https://politicsandwar.com/nation/id=%d', $nationId);
    }

    protected function allianceUrl(int $allianceId): string
    {
        return sprintf('https://politicsandwar.com/alliance/id=%d', $allianceId);
    }
}
