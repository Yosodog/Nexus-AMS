@extends('layouts.admin')

@section('title', 'Repayments')

@section('content')
    <header class="nexus-page-header">
        <div class="nexus-page-header__copy">
            <h1 class="nexus-page-title">Repayments</h1>
            <p class="nexus-page-summary">Former members who left before their grants were clear, or with a loan still open.</p>
        </div>
        <div class="nexus-page-header__actions">
            <span class="nexus-status {{ $formerMemberDebts->isNotEmpty() ? 'nexus-status--warning' : 'nexus-status--success' }}">
                {{ number_format($formerMemberDebts->count()) }} {{ $formerMemberDebts->count() === 1 ? 'person owes' : 'people owe' }}
            </span>
        </div>
    </header>

    <section class="nexus-panel nexus-panel--raised" aria-labelledby="outstanding-repayments-title">
        <div class="nexus-panel__header">
            <div>
                <h2 id="outstanding-repayments-title" class="nexus-section-title">Still owed</h2>
                <p class="nexus-body-muted mt-1">Resolving a grant records your decision. It does not move money. Loans are settled on their own page.</p>
            </div>
        </div>
        @if ($formerMemberDebts->isNotEmpty())
            @include('admin.grants.partials.former-member-debts')
        @else
            <div class="nexus-empty-state">
                <x-icon name="o-check-circle" class="size-8 text-success" aria-hidden="true" />
                <div>
                    <h3 class="font-semibold">Nobody owes the alliance</h3>
                    <p class="mt-1 text-sm nexus-text-muted">Former members appear here when they leave with a grant to repay or an active loan.</p>
                </div>
            </div>
        @endif
    </section>

    @if ($canViewHistory)
        <section class="nexus-panel" aria-labelledby="resolved-repayments-title">
            <div class="nexus-panel__header">
                <div>
                    <h2 id="resolved-repayments-title" class="nexus-section-title">Resolved grants</h2>
                    <p class="nexus-body-muted mt-1">Newest decisions first.</p>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="nexus-table" data-sortable="false">
                    <thead>
                        <tr>
                            <th scope="col">Former member</th>
                            <th scope="col">Grant</th>
                            <th scope="col">Amount</th>
                            <th scope="col">Decision</th>
                            <th scope="col">Decided by</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($resolvedRepayments as $repayment)
                            <tr>
                                <td>
                                    <x-pw-nation-link :nation-id="$repayment->nation_id" :label="$repayment->nation?->leader_name ?? $repayment->leader_name ?? 'Nation #'.$repayment->nation_id" class="font-medium text-primary" />
                                    <div class="text-sm nexus-text-muted">Left {{ $repayment->detected_at->format('M j, Y') }}</div>
                                </td>
                                <td>
                                    <div class="font-medium">{{ $repayment->label }}</div>
                                    <div class="text-sm nexus-text-muted">Had to stay until {{ $repayment->stay_until->format('M j, Y') }}</div>
                                </td>
                                <td><x-resource-amounts :amounts="$repayment->amounts" /></td>
                                <td><x-nexus-status :label="$repayment->status->label()" :intent="$repayment->status->intent()" :icon="$repayment->status->icon()" /></td>
                                <td>
                                    <div>{{ $repayment->resolver?->name ?? 'Unknown user' }}</div>
                                    <div class="text-sm nexus-text-muted">{{ $repayment->resolved_at?->format('M j, Y') }}</div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center nexus-text-muted">No grant repayments have been resolved yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($resolvedRepayments->hasPages())
                <div class="border-t border-base-300 px-5 py-4">{{ $resolvedRepayments->links() }}</div>
            @endif
        </section>
    @endif
@endsection
