@extends('layouts.admin')

@section('title', 'Counter reimbursements | Milcom')

@php
    $canPay = $operation->acceptsReimbursements() && auth()->user()->can('manage-accounts');
    $summary = $losses['summary'];
    $submittedNationId = (int) old('nation_id', 0);
    $resourceLabels = ['gasoline' => 'Gasoline', 'munitions' => 'Munitions', 'steel' => 'Steel', 'aluminum' => 'Aluminum'];
    $resourceVector = static fn (array $amounts): string => collect($resourceLabels)
        ->map(static fn (string $label, string $key): string => $label.' '.number_format((float) data_get($amounts, $key, 0), 2))
        ->implode(' · ');
    $isTerminal = $operation->status->isTerminal();
@endphp

@section('content')
    <x-header :title="$operation->name" separator use-h1>
        <x-slot:subtitle>Pay members back for what they lost fighting this target.</x-slot:subtitle>
        <x-slot:actions>
            <span class="nexus-status nexus-status--neutral">{{ $operation->status->presentation()['label'] }}</span>
            @if ($isTerminal)
                <a href="{{ route('admin.milcom.archive.show', $operation) }}" class="btn btn-outline">Back to history</a>
            @else
                <a href="{{ route('admin.milcom.counters', ['operation' => $operation->id]) }}" class="btn btn-outline">Back to counter</a>
            @endif
        </x-slot:actions>
    </x-header>

    @include('admin.milcom.partials.navigation', ['milcomCurrent' => $isTerminal ? 'archive' : 'counters'])

    @if (! $operation->acceptsReimbursements())
        <div class="alert alert-info" role="note">Payments open once this counter's team has been approved. Losses are shown so far.</div>
    @elseif (! $canPay)
        <div class="alert alert-info" role="note">You can view these losses. Paying members also needs the manage-accounts permission.</div>
    @endif

    @if ($losses['trade_price_as_of'] === null)
        <div class="alert alert-warning" role="note">Trade prices are unavailable, so tanks, aircraft, and ships are valued without their steel and aluminum.</div>
    @endif

    @if ($summary['claimed_elsewhere_count'] > 0)
        <div class="alert alert-info" role="note">{{ number_format($summary['claimed_elsewhere_count']) }} {{ str('war')->plural($summary['claimed_elsewhere_count']) }} left out because another counter already reimbursed {{ $summary['claimed_elsewhere_count'] === 1 ? 'it' : 'them' }}.</div>
    @endif

    <section class="nexus-metrics" aria-label="Reimbursement summary">
        <div class="nexus-metric"><span class="nexus-stat-label">Wars</span><strong class="nexus-stat-value">{{ number_format($summary['war_count']) }}</strong><span class="nexus-stat-helper">{{ number_format($summary['active_war_count']) }} still active</span></div>
        <div class="nexus-metric"><span class="nexus-stat-label">Units and infrastructure lost</span><strong class="nexus-stat-value">${{ number_format($summary['total_cost'], 2) }}</strong><span class="nexus-stat-helper">Resources are paid as amounts</span></div>
        <div class="nexus-metric"><span class="nexus-stat-label">Reimbursed</span><strong class="nexus-stat-value text-success">${{ number_format($summary['reimbursed_total'], 2) }}</strong></div>
        <div class="nexus-metric"><span class="nexus-stat-label">Remaining</span><strong class="nexus-stat-value">${{ number_format($summary['outstanding_total'], 2) }}</strong></div>
    </section>

    <section class="nexus-panel" aria-labelledby="reimburse-members-title">
        <div class="nexus-panel__header">
            <div>
                <h2 id="reimburse-members-title" class="nexus-section-title">Members</h2>
                <p class="mt-1 text-sm text-base-content/65">Amounts start at everything that is still unpaid. Lower them for a partial payment.</p>
            </div>
        </div>
        <div class="divide-y divide-base-300">
            @forelse ($losses['participants'] as $nationId => $member)
                @php
                    $isSubmitted = $submittedNationId === $nationId;
                    $value = static fn (string $field, float $default): string => (string) ($isSubmitted ? old($field, number_format($default, 2, '.', '')) : number_format($default, 2, '.', ''));
                    $hasRemaining = $member['outstanding_cost'] > 0 || array_sum($member['outstanding_resources']) > 0;
                    $defaultAccountId = ($member['accounts']->firstWhere('frozen', false) ?? $member['accounts']->first())?->id;
                    $fields = [
                        ...collect($resourceLabels)->map(static fn (string $label, string $key): array => ['label' => $label, 'max' => $member['outstanding_resources'][$key]])->all(),
                        'unit_loss_cost' => ['label' => 'Military losses ($)', 'max' => $member['outstanding_unit_loss_cost']],
                        'infra_loss_cost' => ['label' => 'Infrastructure losses ($)', 'max' => $member['outstanding_infra_loss_cost']],
                    ];
                @endphp
                <article class="grid gap-5 p-4 md:p-5 xl:grid-cols-[minmax(16rem,0.6fr)_minmax(0,1.4fr)]" data-reimbursement-member="{{ $nationId }}">
                    <div class="grid content-start gap-2 text-sm">
                        <h3 class="text-base font-semibold">
                            <x-pw-nation-link :nation-id="$nationId" :label="$member['nation']->nation_name" />
                            <span class="font-normal nexus-text-muted">{{ $member['nation']->leader_name }}</span>
                        </h3>
                        <p>{{ number_format($member['war_count']) }} {{ str('war')->plural($member['war_count']) }}, {{ number_format($member['active_war_count']) }} still active</p>
                        <p>Lost ${{ number_format($member['total_cost'], 2) }} in units and infrastructure</p>
                        <p class="nexus-text-muted">Used {{ $resourceVector($member['resources']) }}</p>
                        @if ($member['reimbursement_count'] > 0)
                            <p>Already paid ${{ number_format($member['reimbursed_total'], 2) }} in {{ number_format($member['reimbursement_count']) }} {{ str('payment')->plural($member['reimbursement_count']) }}</p>
                            <p class="nexus-text-muted">Paid {{ $resourceVector($member['reimbursed_resources']) }}</p>
                        @endif
                    </div>

                    @if (! $hasRemaining)
                        <p class="self-center text-sm"><span class="nexus-status {{ $member['reimbursement_count'] > 0 ? 'nexus-status--success' : 'nexus-status--neutral' }}">{{ $member['reimbursement_count'] > 0 ? 'Fully reimbursed' : 'No losses recorded' }}</span></p>
                    @elseif ($member['accounts']->isEmpty())
                        <p class="self-center text-sm text-warning">${{ number_format($member['outstanding_cost'], 2) }} remaining. This member needs a bank account before they can be paid.</p>
                    @else
                        <form
                            method="POST"
                            action="{{ route('admin.milcom.counters.reimbursements.store', $operation) }}"
                            data-confirm="Pay {{ $member['nation']->nation_name }} the amounts entered? Their account is credited right away."
                            data-confirm-title="Pay reimbursement"
                            data-confirm-label="Pay member"
                        >
                            @csrf
                            <input type="hidden" name="nation_id" value="{{ $nationId }}">
                            <input type="hidden" name="idempotency_key" value="{{ $isSubmitted ? old('idempotency_key', (string) str()->uuid()) : str()->uuid() }}">
                            <fieldset class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" @disabled(! $canPay)>
                                <legend class="sr-only">Reimbursement for {{ $member['nation']->nation_name }}</legend>
                                @foreach ($fields as $field => $meta)
                                    <label class="block">
                                        <span class="label px-0 text-sm">{{ $meta['label'] }}</span>
                                        <input type="number" step="0.01" min="0" max="{{ number_format($meta['max'], 2, '.', '') }}" name="{{ $field }}" value="{{ $value($field, $meta['max']) }}" class="input input-sm w-full tabular-nums" required>
                                        @if ($isSubmitted)
                                            @error($field)<span class="mt-1 block text-xs text-error">{{ $message }}</span>@enderror
                                        @endif
                                    </label>
                                @endforeach
                                <label class="block">
                                    <span class="label px-0 text-sm">Pay into</span>
                                    <select name="account_id" class="select select-sm w-full" required>
                                        @foreach ($member['accounts'] as $account)
                                            <option value="{{ $account->id }}" @selected((int) ($isSubmitted ? old('account_id', $defaultAccountId) : $defaultAccountId) === (int) $account->id)>{{ $account->name }}{{ $account->frozen ? ' (Frozen)' : '' }}</option>
                                        @endforeach
                                    </select>
                                    @if ($isSubmitted)
                                        @error('account_id')<span class="mt-1 block text-xs text-error">{{ $message }}</span>@enderror
                                    @endif
                                </label>
                                <label class="block lg:col-span-2">
                                    <span class="label px-0 text-sm">Note (optional)</span>
                                    <input type="text" name="note" maxlength="255" value="{{ $isSubmitted ? old('note') : '' }}" class="input input-sm w-full">
                                </label>
                                <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2 lg:col-span-3">
                                    <p class="text-sm">Remaining money: <strong class="tabular-nums">${{ number_format($member['outstanding_cost'], 2) }}</strong></p>
                                    <button type="submit" class="btn btn-primary btn-sm">Pay reimbursement</button>
                                </div>
                            </fieldset>
                        </form>
                    @endif
                </article>
            @empty
                <div class="nexus-empty-state">No members have fought this target yet.</div>
            @endforelse
        </div>
    </section>

    <section class="nexus-panel" aria-labelledby="counter-wars-title">
        <div class="nexus-panel__header">
            <div>
                <h2 id="counter-wars-title" class="nexus-section-title">Wars counted</h2>
                <p class="mt-1 text-sm text-base-content/65">Wars between this target and our members while the counter was open.@if ($losses['trade_price_as_of'] !== null) Trade prices are the 24-hour average as of {{ $losses['trade_price_as_of'] }}.@endif</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="table" data-sortable="false">
                <thead><tr><th scope="col">War</th><th scope="col">Member</th><th scope="col">Resources used</th><th scope="col">Units lost</th><th scope="col" class="text-right">Military</th><th scope="col" class="text-right">Infrastructure</th></tr></thead>
                <tbody>
                    @forelse ($losses['wars'] as $war)
                        <tr>
                            <td>
                                <a href="https://politicsandwar.com/nation/war/timeline/war={{ $war['war_id'] }}" target="_blank" rel="noopener noreferrer" class="link">#{{ $war['war_id'] }}<span class="sr-only"> (opens in a new tab)</span></a>
                                <div class="text-xs nexus-text-muted">{{ $war['date']?->diffForHumans() ?? 'Unknown date' }} · {{ $war['is_active'] ? 'Active' : 'Ended' }}</div>
                            </td>
                            <td><x-pw-nation-link :nation-id="$war['nation_id']" :label="$war['nation']->nation_name" /><div class="text-xs nexus-text-muted">{{ str($war['role'])->headline() }}</div></td>
                            <td class="min-w-64 whitespace-normal">{{ $resourceVector($war['resources']) }}<div class="text-xs nexus-text-muted">Worth ${{ number_format($war['resources_cost'], 2) }}</div></td>
                            <td class="min-w-56 whitespace-normal">{{ collect($war['units'])->map(fn (int $count, string $unit): string => str($unit)->headline().' '.number_format($count))->implode(' · ') }}</td>
                            <td class="text-right tabular-nums">${{ number_format($war['unit_loss_cost'], 2) }}</td>
                            <td class="text-right tabular-nums">${{ number_format($war['infra_loss_cost'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="nexus-empty-state">No wars recorded for this counter.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="nexus-panel" aria-labelledby="reimbursement-history-title">
        <div class="nexus-panel__header"><h2 id="reimbursement-history-title" class="nexus-section-title">Payment history</h2></div>
        <div class="overflow-x-auto">
            <table class="table" data-sortable="false">
                <thead><tr><th scope="col">Paid</th><th scope="col">Member</th><th scope="col">Account</th><th scope="col">Resources</th><th scope="col" class="text-right">Money</th><th scope="col">Paid by</th></tr></thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td class="whitespace-nowrap">{{ $payment->created_at?->diffForHumans() }}</td>
                            <td><x-pw-nation-link :nation-id="$payment->nation_id" :label="$payment->nation?->nation_name ?? 'Nation #'.$payment->nation_id" /></td>
                            <td>{{ $payment->account?->name ?? 'Unknown account' }}</td>
                            <td class="min-w-64 whitespace-normal">{{ $resourceVector($payment->only(array_keys($resourceLabels))) }}@if ($payment->note)<div class="text-xs nexus-text-muted">{{ $payment->note }}</div>@endif</td>
                            <td class="text-right tabular-nums">${{ number_format($payment->total_cost, 2) }}<div class="text-xs nexus-text-muted">Military ${{ number_format($payment->unit_loss_cost, 2) }} · Infrastructure ${{ number_format($payment->infra_loss_cost, 2) }}</div></td>
                            <td>{{ $payment->reimbursedByUser?->name ?? 'Unknown' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="nexus-empty-state">No reimbursements paid for this counter yet.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($payments->hasPages())<div class="nexus-panel__footer">{{ $payments->links() }}</div>@endif
    </section>
@endsection
