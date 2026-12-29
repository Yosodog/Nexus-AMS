@extends('layouts.main')

@php use Illuminate\Support\Str; @endphp

@section('content')
    <div class="rounded-lg border border-base-300 bg-base-100 p-6 shadow mb-6">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div>
                <p class="text-xs uppercase tracking-wide nexus-text-muted">Grant program</p>
                <h1 class="inline-flex items-center gap-2 text-3xl font-bold text-primary sm:text-4xl">
                    {{ ucwords($grant->name) }}
                </h1>
                <p class="text-sm text-base-content/70">Review the payout, eligibility requirements, and apply with your preferred account.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('grants.history') }}" class="btn btn-ghost btn-sm">My grant history</a>
                <span class="badge badge-outline">{{ $grant->is_one_time ? 'One-time' : 'Reusable' }}</span>
                @if (($eligibilityReport['passes'] ?? false) === true)
                    <span class="badge badge-success badge-outline">Eligible</span>
                @elseif (! empty($eligibilityReport['summary']))
                    <span class="badge badge-warning badge-outline">Requirements not met</span>
                @endif
            </div>
        </div>
    </div>

    <div class="space-y-6">
        <x-utils.card title="Grant details" extraClasses="shadow-sm border border-base-300">
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                @if ($grant->money > 0)
                    <div class="rounded-xl bg-base-200 p-4">
                        <div class="text-xs uppercase tracking-wide nexus-text-muted">Money</div>
                        <div class="mt-2 text-xl font-semibold text-success">${{ number_format($grant->money) }}</div>
                    </div>
                @endif

                @foreach (['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food'] as $resource)
                    @if ((int) $grant->$resource > 0)
                        <div class="rounded-xl bg-base-200 p-4">
                            <div class="text-xs uppercase tracking-wide nexus-text-muted">{{ ucfirst($resource) }}</div>
                            <div class="mt-2 text-xl font-semibold text-success">{{ number_format($grant->$resource) }}</div>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="mt-4">
                <span class="badge badge-outline badge-lg">
                    {{ $grant->is_one_time ? 'One-time Grant' : 'Reusable Grant' }}
                </span>
            </div>
        </x-utils.card>

        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1.4fr)_minmax(20rem,1fr)]">
            <x-utils.card title="Eligibility" extraClasses="shadow-sm border border-base-300">
                @if (! empty($eligibilityReport['summary']))
                    <div class="space-y-3">
                        @foreach ($eligibilityReport['summary'] as $summary)
                            <div class="flex items-start gap-3 rounded-xl border border-base-300 bg-base-200/70 px-4 py-3">
                                <span class="mt-0.5 text-primary">•</span>
                                <p class="text-sm text-base-content/80">{{ $summary }}</p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-xl border border-dashed border-base-300 bg-base-200/60 px-4 py-4 text-sm text-base-content/70">
                        This grant does not have custom eligibility requirements beyond the standard alliance and application checks.
                    </div>
                @endif

                @if (! empty($eligibilityReport['failures']))
                    <div class="alert alert-warning mt-4">
                        <div>
                            <div class="font-semibold">You do not currently meet this grant's requirements.</div>
                            <ul class="mt-2 space-y-1 text-sm">
                                @foreach ($eligibilityReport['failures'] as $failure)
                                    <li>{{ $failure }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                    <x-contextual-help title="Why this grant is blocked" owner="Finance policy" class="mt-4">
                        <x-slot:why>
                            Eligibility is checked against the current grant rules and the latest synchronized nation and account data. A failed check prevents an application that staff could not approve safely.
                        </x-slot:why>
                        <x-slot:next>
                            Correct the items listed above, then reload this page after the affected nation or account data has refreshed. Repeated submissions will not bypass a failed rule.
                        </x-slot:next>
                        <x-slot:timing>
                            Local account changes appear immediately. Politics &amp; War changes appear after the next successful nation synchronization.
                        </x-slot:timing>
                        <x-slot:support>
                            Contact alliance finance staff with the grant name and the failed requirement. Do not include passwords, API keys, or recovery codes.
                        </x-slot:support>
                    </x-contextual-help>
                @elseif (! empty($eligibilityReport['summary']))
                    <div class="alert alert-success mt-4">
                        <span>You currently meet the custom eligibility requirements for this grant.</span>
                    </div>
                @endif
            </x-utils.card>

            <div class="space-y-6 lg:self-start">
                @if ($alreadyApplied)
                    <div class="alert alert-info shadow-sm">
                    <span class="text-lg">You have already received this grant.</span>
                    </div>
                @else
                    @include('grants.partials.repayment-notice')
                    <x-utils.card title="Apply for this grant" extraClasses="shadow-sm border border-base-300">
                        <form method="POST" action="{{ route('grants.apply', $grant->slug) }}" id="grant-application-form" class="space-y-4">
                            @csrf

                            <x-form.error-summary
                                id="grant-application-errors"
                                title="We could not submit this grant application."
                                :field-ids="['account_id' => 'grant-account']"
                            />

                            <x-form.select
                                id="grant-account"
                                name="account_id"
                                label="Deposit account"
                                :aria-invalid="$errors->has('account_id') ? 'true' : null"
                                :aria-errormessage="$errors->has('account_id') ? 'grant-account-error' : null"
                                required
                            >
                                <x-slot:help>Grant resources will be deposited into this account after approval.</x-slot:help>
                                <option value="">-- Choose an account --</option>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}" @selected((string) old('account_id') === (string) $account->id)>
                                        {{ $account->name }} (Balance: ${{ number_format($account->money) }})
                                    </option>
                                @endforeach
                            </x-form.select>

                            <button type="submit" class="btn btn-primary w-full sm:w-auto" @disabled(! empty($eligibilityReport['failures']))>
                                Apply for grant
                            </button>
                        </form>
                    </x-utils.card>
                @endif
            </div>
        </div>

        @if (! empty($grant->description))
            <x-utils.card title="Grant overview" extraClasses="bg-base-100 shadow border border-base-200">
                <div class="prose max-w-none">
                    {!! Str::of($grant->description)->markdown([
                        'html_input' => 'strip',
                        'allow_unsafe_links' => false,
                    ]) !!}
                </div>
            </x-utils.card>
        @endif
    </div>
@endsection
