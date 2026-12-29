{{-- $repaymentDays is null when this grant never has to be paid back. --}}
@if ($repaymentDays !== null)
    <div class="alert alert-info items-start" role="note">
        <x-icon name="o-information-circle" class="size-5" aria-hidden="true" />
        <div>
            <p class="font-semibold">Stay {{ $repaymentDays }} {{ str('day')->plural($repaymentDays) }} or pay it back</p>
            <p class="text-sm">If you leave the alliance within {{ $repaymentDays }} {{ str('day')->plural($repaymentDays) }} of being paid, you have to return this grant.</p>
        </div>
    </div>
@endif
