@php
    use App\DataTransferObjects\GrantRepayments\FormerMemberDebt;
    use App\Enums\DepartureDetection;
    use App\Enums\GrantRepaymentStatus;

    $viewer = auth()->user();
    $canBypassSelfRestrictions = $viewer?->can('bypass-self-restrictions') ?? false;
@endphp

<div class="divide-y divide-base-300">
    @foreach ($formerMemberDebts as $debt)
        @php
            $isOwnDebt = ! $canBypassSelfRestrictions && $viewer?->nation_id !== null && (int) $viewer->nation_id === $debt->nationId;
            $manageable = $isOwnDebt
                ? collect()
                : $debt->repayments->filter(fn ($repayment) => $viewer?->can($repayment->program->manageAbility()));
            $grantTotals = $debt->grantTotals();
            $foundByCheck = $debt->repayments->contains(fn ($repayment) => $repayment->detected_by === DepartureDetection::ScheduledCheck);
        @endphp
        <article class="space-y-4 px-5 py-5" aria-labelledby="former-member-{{ $debt->nationId }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 id="former-member-{{ $debt->nationId }}" class="font-semibold">
                            <x-pw-nation-link :nation-id="$debt->nationId" :label="$debt->leaderName()" class="text-primary" />
                        </h3>
                        @if ($debt->isMember)
                            <x-nexus-status label="Rejoined" intent="active" icon="arrow-path" />
                        @elseif ($debt->isDeleted())
                            <x-nexus-status label="Nation deleted" intent="neutral" icon="x-circle" />
                        @endif
                    </div>
                    <p class="mt-1 text-sm nexus-text-muted">
                        {{ $debt->nationName() ?? 'Unknown nation name' }} · Nation #{{ $debt->nationId }}
                        @if (! $debt->isMember && ! $debt->isDeleted())
                            · {{ $debt->nation->alliance?->name ? 'Now in '.$debt->nation->alliance->name : 'Not in an alliance' }}
                        @endif
                    </p>
                    @if ($debt->detectedAt())
                        <p class="mt-1 text-sm nexus-text-muted">
                            {{ $foundByCheck ? 'Found by the hourly check' : 'Left' }}
                            <x-time.display :value="$debt->detectedAt()" :server-now="now()" />
                        </p>
                    @endif
                </div>

                @if ($grantTotals !== [])
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide nexus-text-muted sm:text-right">Total grants to repay</p>
                        <x-resource-amounts :amounts="$grantTotals" class="mt-2 sm:justify-end" />
                    </div>
                @endif
            </div>

            @if ($debt->repayments->isNotEmpty())
                <ul class="divide-y divide-base-300 rounded-md border border-base-300" aria-label="Grants {{ $debt->leaderName() }} has to repay">
                    @foreach ($debt->repayments as $repayment)
                        <li class="grid gap-3 p-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-center">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $repayment->label }}</p>
                                <p class="mt-0.5 text-sm nexus-text-muted">
                                    Paid {{ $repayment->granted_at->format('M j, Y') }} · had to stay until {{ $repayment->stay_until->format('M j, Y') }}
                                </p>
                            </div>
                            <x-resource-amounts :amounts="$repayment->amounts" />
                            @if ($manageable->contains($repayment))
                                <form method="POST" action="{{ route('admin.grants.repayments.resolve') }}" class="flex flex-wrap gap-2 lg:justify-end">
                                    @csrf
                                    <input type="hidden" name="repayment_ids[]" value="{{ $repayment->id }}">
                                    <button type="submit" name="resolution" value="{{ GrantRepaymentStatus::Paid->value }}" class="btn btn-success btn-sm" data-confirm="Mark the {{ $repayment->label }} as paid back by {{ $debt->leaderName() }}? This records the decision and does not move any money." data-confirm-title="Mark grant as paid?" data-confirm-label="Mark paid">Mark paid</button>
                                    <button type="submit" name="resolution" value="{{ GrantRepaymentStatus::NotRequired->value }}" class="btn btn-outline btn-sm" data-confirm="Drop the {{ $repayment->label }}? {{ $debt->leaderName() }} will not have to pay it back." data-confirm-title="Mark grant as not required?" data-confirm-label="Mark not required">Not required</button>
                                </form>
                            @elseif ($isOwnDebt)
                                <span class="text-sm nexus-text-muted">Another staff member must decide.</span>
                            @else
                                <x-nexus-status label="View only" intent="neutral" icon="lock-closed" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($manageable->count() > 1)
                <form method="POST" action="{{ route('admin.grants.repayments.resolve') }}" class="flex flex-wrap items-center gap-2">
                    @csrf
                    @foreach ($manageable as $repayment)
                        <input type="hidden" name="repayment_ids[]" value="{{ $repayment->id }}">
                    @endforeach
                    <span class="mr-1 text-sm font-medium">All {{ $manageable->count() }} grants:</span>
                    <button type="submit" name="resolution" value="{{ GrantRepaymentStatus::Paid->value }}" class="btn btn-success btn-outline btn-sm" data-confirm="Mark all {{ $manageable->count() }} grants as paid back by {{ $debt->leaderName() }}? This records the decision and does not move any money." data-confirm-title="Mark all grants as paid?" data-confirm-label="Mark all paid">Mark all paid</button>
                    <button type="submit" name="resolution" value="{{ GrantRepaymentStatus::NotRequired->value }}" class="btn btn-outline btn-sm" data-confirm="Drop all {{ $manageable->count() }} grants? {{ $debt->leaderName() }} will not have to pay any of them back." data-confirm-title="Mark all grants as not required?" data-confirm-label="Mark none required">None required</button>
                </form>
            @endif

            @if ($debt->loans->isNotEmpty())
                <div>
                    <p class="text-sm font-medium">
                        {{ $debt->loans->count() === 1 ? 'Active loan' : 'Active loans' }}:
                        <span class="tabular-nums">${{ number_format($debt->loanTotal(), 2) }}</span> still owed
                    </p>
                    <ul class="mt-1 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                        @foreach ($debt->loans as $loan)
                            <li>
                                <a href="{{ route('admin.loans.view', ['Loan' => $loan->id]) }}" class="font-semibold text-primary underline-offset-4 hover:underline">Loan #{{ $loan->id }}</a>
                                <span class="tabular-nums nexus-text-muted">${{ number_format(FormerMemberDebt::loanBalance($loan), 2) }} · {{ $loan->statusPresentation()['label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </article>
    @endforeach
</div>
