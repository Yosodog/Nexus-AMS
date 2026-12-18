<?php

namespace App\Services;

use App\Models\MarketResource;
use App\Models\MarketTransaction;
use Illuminate\Database\Eloquent\Collection;

/**
 * Staff management of alliance market resources, shared by the admin page and the public API.
 */
class MarketResourceAdminService
{
    private const RECENT_TRANSACTION_LIMIT = 50;

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * The latest member sales to the alliance market.
     *
     * @return Collection<int, MarketTransaction>
     */
    public function recentTransactions(): Collection
    {
        return MarketTransaction::query()
            ->with(['user', 'nation', 'account'])
            ->latest()
            ->limit(self::RECENT_TRANSACTION_LIMIT)
            ->get();
    }

    /**
     * Flip whether members can sell the resource to the alliance.
     */
    public function toggle(MarketResource $marketResource): MarketResource
    {
        $before = $marketResource->is_enabled;
        $marketResource->is_enabled = ! $marketResource->is_enabled;
        $marketResource->save();

        $this->auditLogger->recordAfterCommit(
            category: 'market',
            action: 'resource_toggled',
            outcome: 'success',
            severity: 'info',
            subject: $marketResource,
            context: [
                'changes' => [
                    'is_enabled' => [
                        'before' => $before,
                        'after' => $marketResource->is_enabled,
                    ],
                ],
            ],
            message: 'Alliance market resource toggled.'
        );

        return $marketResource;
    }

    /**
     * @param  array{adjustment_percent: mixed, buy_cap_remaining: mixed}  $validated  Output of UpdateMarketResourceRequest.
     */
    public function update(MarketResource $marketResource, array $validated): MarketResource
    {
        $before = [
            'adjustment_percent' => (float) $marketResource->adjustment_percent,
            'buy_cap_remaining' => (float) $marketResource->buy_cap_remaining,
        ];

        $marketResource->update($validated);

        $this->auditLogger->recordAfterCommit(
            category: 'market',
            action: 'resource_updated',
            outcome: 'success',
            severity: 'info',
            subject: $marketResource,
            context: [
                'changes' => [
                    'adjustment_percent' => [
                        'before' => $before['adjustment_percent'],
                        'after' => (float) $marketResource->adjustment_percent,
                    ],
                    'buy_cap_remaining' => [
                        'before' => $before['buy_cap_remaining'],
                        'after' => (float) $marketResource->buy_cap_remaining,
                    ],
                ],
            ],
            message: 'Alliance market resource updated.'
        );

        return $marketResource;
    }
}
