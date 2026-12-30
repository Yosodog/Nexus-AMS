@props([
    'amounts' => [],
])

@php
    // Stored amounts come back in whatever key order the database keeps, so always sort them for display.
    $orderedAmounts = collect(\App\Services\PWHelperService::resources())
        ->mapWithKeys(fn (string $resource): array => [$resource => (float) ($amounts[$resource] ?? 0)])
        ->filter(fn (float $amount): bool => $amount > 0);
@endphp

{{-- A compact list of resource amounts, such as a grant payout. Money comes first when present. --}}
<ul {{ $attributes->class('flex flex-wrap gap-2') }}>
    @forelse ($orderedAmounts as $resource => $amount)
        <li class="nexus-status nexus-status--neutral tabular-nums">
            {{ $resource === 'money' ? '$'.number_format($amount) : number_format($amount).' '.$resource }}
        </li>
    @empty
        <li class="text-sm nexus-text-muted">No payout recorded</li>
    @endforelse
</ul>
