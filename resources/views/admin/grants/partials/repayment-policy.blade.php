@php
    use App\Services\Settings\FinancePolicySettings;

    $policyHasErrors = $errors->getBag('grantRepaymentPolicy')->isNotEmpty();
    $programNoun = str($program->label())->lower();
@endphp

<details id="grant-repayment-policy" class="nexus-panel" @if ($policyHasErrors) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 marker:hidden">
        <span>
            <span class="block font-semibold">Repayment when a member leaves</span>
            <span class="mt-0.5 block text-sm nexus-text-muted">
                @if ($repaymentRequired)
                    Members who leave within {{ $repaymentDays }} {{ str('day')->plural($repaymentDays) }} of being paid are flagged to pay the grant back.
                @else
                    Members keep their {{ $programNoun }} no matter when they leave.
                @endif
            </span>
        </span>
        <span class="flex items-center gap-2">
            <span class="nexus-status {{ $repaymentRequired ? 'nexus-status--success' : 'nexus-status--neutral' }}">
                {{ $repaymentRequired ? 'On' : 'Off' }}
            </span>
            <x-icon name="o-chevron-down" class="size-4 nexus-text-muted" aria-hidden="true" />
        </span>
    </summary>

    @can($program->manageAbility())
        <form method="POST" action="{{ route('admin.grants.repayments.policy', $program) }}" class="space-y-5 border-t border-base-300 p-5">
            @csrf
            <input type="hidden" name="repayment_required" value="0">
            <x-form.toggle
                id="repayment-required"
                name="repayment_required"
                label="Require repayment"
                hint="Turning this off stops new flags. Repayments that are already flagged stay open until someone resolves them."
                error-bag="grantRepaymentPolicy"
                :checked="$repaymentRequired"
                class="toggle-primary"
            />
            <div class="max-w-xs">
                <x-form.input
                    id="repayment-days"
                    name="repayment_days"
                    type="number"
                    label="Days a member has to stay"
                    hint="Counted from the day the grant is paid. A new number only applies to grants approved after you save."
                    error-bag="grantRepaymentPolicy"
                    :value="$repaymentDays"
                    min="1"
                    :max="FinancePolicySettings::MAX_GRANT_REPAYMENT_DAYS"
                    inputmode="numeric"
                    required
                />
            </div>
            <x-form.toggle
                id="repayment-cover-existing"
                name="cover_existing"
                label="Also cover grants current members already received"
                hint="Counts from the day each grant was paid. Former members are never included."
                error-bag="grantRepaymentPolicy"
                class="toggle-primary"
            />
            <div class="nexus-form-actions">
                <button class="btn btn-primary" type="submit">Save repayment rule</button>
            </div>
        </form>
    @else
        <p class="border-t border-base-300 p-5 text-sm nexus-text-muted">You need permission to manage {{ $programNoun }} to change this rule.</p>
    @endcan
</details>
