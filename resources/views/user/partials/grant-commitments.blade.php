{{-- Grants the member would have to pay back if they left now. Only included when there are any. --}}
<section class="nexus-panel" aria-labelledby="grant-commitments-heading">
    <div class="nexus-panel__header">
        <div>
            <h2 id="grant-commitments-heading" class="nexus-section-title">Grants to repay if you leave</h2>
            <p class="nexus-body-muted mt-1">You keep each grant once its date passes. If you leave the alliance before then, you have to pay it back.</p>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide nexus-text-muted sm:text-right">Total if you left today</p>
            <x-resource-amounts
                :amounts="\App\DataTransferObjects\GrantRepayments\FormerMemberDebt::sumAmounts($grantCommitments->pluck('amounts'))"
                class="mt-2 sm:justify-end"
            />
        </div>
    </div>

    <ul class="divide-y divide-base-300" aria-label="Grants to repay if you leave">
        @foreach ($grantCommitments as $commitment)
            <li class="grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-center sm:p-5">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $commitment->label }}</p>
                    <p class="mt-0.5 text-sm nexus-text-muted">Paid {{ $commitment->grantedAt->format('M j, Y') }}</p>
                </div>
                <x-resource-amounts :amounts="$commitment->amounts" />
                <div class="sm:text-right">
                    <p class="font-medium">Yours to keep on {{ $commitment->stayUntil->format('M j, Y') }}</p>
                    <p class="mt-0.5 text-sm nexus-text-muted"><x-time.display :value="$commitment->stayUntil" :server-now="now()" /></p>
                </div>
            </li>
        @endforeach
    </ul>
</section>
