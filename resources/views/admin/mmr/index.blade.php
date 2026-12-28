@extends('layouts.admin')

@section('content')
    @php
        $mmrService = app(\App\Services\MMRService::class);
        $resourceFields = $mmrService->getResourceFields();
        $readinessFields = ['barracks', 'factories', 'hangars', 'drydocks', 'missiles', 'nukes', 'spies'];
        $unitFields = ['soldiers', 'tanks', 'aircraft', 'ships', 'missiles', 'nukes', 'spies'];
        $weightTotal = array_sum($weights ?? []);
    @endphp

    <x-header title="Minimum Military Requirements" separator use-h1>
        <x-slot:subtitle>Manage tier definitions, weighting, assistant settings, and member readiness in one place.</x-slot:subtitle>
    </x-header>

    <div class="space-y-6">
        <div>
            <h2 class="text-lg font-semibold">Defined MMR Tiers</h2>
            <p class="text-sm nexus-text-muted">
                Each city-count tier defines per-city minimum resource and unit expectations. Tier 0 is the fallback and cannot be deleted.
            </p>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,28rem)_minmax(0,1fr)]">
            <x-card title="Create a New Tier">
                <p class="mb-4 text-sm nexus-text-muted">Add the city count first, then use the configuration section below to set per-city minimums.</p>

                <form method="POST" action="{{ route('admin.mmr.store') }}" class="space-y-4">
                    @csrf

                    <label class="block space-y-2">
                        <span class="text-sm font-medium">City count</span>
                        <input type="number" id="city_count" name="city_count" class="input w-full" placeholder="e.g. 15" min="1" required>
                    </label>

                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <x-icon name="o-plus-circle" class="size-4" />
                            Add Tier
                        </button>
                        <a href="#tier-config-table" class="btn btn-outline btn-sm">Jump to configuration</a>
                    </div>

                    <div class="rounded-box border border-base-300 bg-base-200/50 p-3 text-sm nexus-text-muted">
                        Use the grouped forms below to enter expected resources and readiness for each tier.
                    </div>
                </form>
            </x-card>

            <x-card title="Tier Housekeeping">
                <p class="mb-4 text-sm nexus-text-muted">Remove tiers you no longer use. Tier 0 is protected.</p>

                <form method="POST" action="{{ route('admin.mmr.destroy') }}" class="space-y-4" data-confirm="Delete this MMR tier? This cannot be undone." data-confirm-title="Delete MMR tier?" data-confirm-label="Delete tier" data-confirm-tone="error">
                    @csrf
                    @method('DELETE')

                    <label class="block space-y-2">
                        <span class="text-sm font-medium">Select tier to delete</span>
                        <select name="tier_id" id="tier_id" class="select w-full" required>
                            <option disabled selected value="">Choose a city count</option>
                            @foreach($tiers as $tier)
                                @if($tier->city_count !== 0)
                                    <option value="{{ $tier->id }}">City Count: {{ $tier->city_count }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label>

                    <div>
                        <button type="submit" class="btn btn-outline btn-error btn-sm">
                            <x-icon name="o-trash" class="size-4" />
                            Delete Tier
                        </button>
                    </div>
                </form>

                <div class="mt-4 rounded-box border border-base-300 bg-base-200/50 p-3 text-sm nexus-text-muted">
                    Tier 0 is the default fallback and cannot be deleted.
                </div>
            </x-card>
        </div>

        <x-card title="Add a Range of Tiers">
            <x-slot:menu>
                <span class="badge badge-info">Values are per city</span>
            </x-slot:menu>

            <form method="POST" action="{{ route('admin.mmr.store-range') }}" class="space-y-6" id="mmrRangeForm">
                @csrf

                <div class="grid gap-6 xl:grid-cols-[minmax(0,20rem)_minmax(0,1fr)]">
                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-3">
                            @foreach(['city_from' => 'First city count', 'city_to' => 'Last city count'] as $field => $label)
                                <label class="block space-y-2">
                                    <span class="text-sm font-medium">{{ $label }}</span>
                                    <input type="number" name="{{ $field }}" value="{{ old($field) }}" class="input w-full @error($field) input-error @enderror" min="1" max="255" step="1" required>
                                </label>
                            @endforeach
                        </div>
                        @error('city_from')
                            <div class="text-sm text-error">{{ $message }}</div>
                        @enderror
                        @error('city_to')
                            <div class="text-sm text-error">{{ $message }}</div>
                        @enderror

                        <p class="text-sm nexus-text-muted" id="mmrRangePreview" aria-live="polite">City counts that already have a tier are skipped.</p>

                        <label class="block space-y-2">
                            <span class="text-sm font-medium">Copy values from</span>
                            <select class="select w-full" id="mmrRangeCopy">
                                <option value="">Enter values myself</option>
                                @foreach($tiers as $tier)
                                    <option value="{{ $tier->id }}">City count {{ $tier->city_count }}</option>
                                @endforeach
                            </select>
                            <span class="block text-sm nexus-text-muted">Fills the fields so you can adjust them before saving.</span>
                        </label>
                    </div>

                    <div class="space-y-6">
                        @include('admin.mmr.partials.value-fields', ['title' => 'Resources', 'badge' => 'Per city', 'fields' => $resourceFields, 'inputName' => 'values', 'placeholder' => '0'])
                        @include('admin.mmr.partials.value-fields', ['title' => 'Readiness', 'badge' => 'Buildings and slots', 'fields' => $readinessFields, 'inputName' => 'values', 'placeholder' => '0'])
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="text-sm nexus-text-muted">Every new tier gets these values. Blank fields are saved as 0.</div>
                    <button type="submit" class="btn btn-primary">
                        <x-icon name="o-plus-circle" class="size-4" />
                        <span id="mmrRangeSubmitLabel">Add tiers</span>
                    </button>
                </div>
            </form>
        </x-card>

        <x-card title="Tier Configuration" id="tier-config-table">
            <x-slot:menu>
                <span class="badge badge-info">Values are per city</span>
            </x-slot:menu>

            <form method="POST" action="{{ route('admin.mmr.updateAll') }}" class="space-y-4">
                @csrf

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="text-sm nexus-text-muted">Numbers are minimum expectations per tier. Empty values default to 0.</div>
                    <button type="submit" class="btn btn-success btn-sm">
                        <x-icon name="o-check" class="size-4" />
                        Save all tiers
                    </button>
                </div>

                <div class="space-y-4">
                    @foreach($tiers as $tier)
                        <div class="collapse collapse-arrow border border-base-300 bg-base-100">
                            <input type="checkbox" @checked($loop->first)>
                            <div class="collapse-title">
                                <div class="flex flex-wrap items-center gap-3">
                                    <span class="badge badge-primary">{{ $tier->city_count }}</span>
                                    <div>
                                        <div class="font-semibold">City count {{ $tier->city_count }}</div>
                                        <div class="text-sm nexus-text-muted">Configure per-city resource minimums and readiness.</div>
                                    </div>
                                </div>
                            </div>
                            <div class="collapse-content space-y-6">
                                <div>
                                    <div class="mb-3 flex flex-wrap items-center gap-2">
                                        <span class="font-semibold">Resource minimums</span>
                                        <span class="badge badge-ghost">Per city</span>
                                    </div>
                                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                                        @foreach($resourceFields as $field)
                                            <label class="block space-y-2">
                                                <span class="text-sm font-medium capitalize">{{ $field }}</span>
                                                <input
                                                    type="number"
                                                    name="tiers[{{ $tier->id }}][{{ $field }}]"
                                                    value="{{ old("tiers.{$tier->id}.{$field}", $tier->$field) }}"
                                                    class="input w-full @error("tiers.{$tier->id}.{$field}") input-error @enderror"
                                                    min="0"
                                                    inputmode="numeric"
                                                    placeholder="{{ ucfirst($field) }}"
                                                >
                                                @error("tiers.{$tier->id}.{$field}")
                                                    <span class="text-xs text-error">{{ $message }}</span>
                                                @enderror
                                            </label>
                                        @endforeach
                                    </div>
                                </div>

                                <div>
                                    <div class="mb-3 flex flex-wrap items-center gap-2">
                                        <span class="font-semibold">Readiness per city</span>
                                        <span class="badge badge-ghost">Buildings and slots</span>
                                    </div>
                                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                                        @foreach($readinessFields as $field)
                                            <label class="block space-y-2">
                                                <span class="text-sm font-medium capitalize">{{ $field }}</span>
                                                <input
                                                    type="number"
                                                    name="tiers[{{ $tier->id }}][{{ $field }}]"
                                                    value="{{ old("tiers.{$tier->id}.{$field}", $tier->$field) }}"
                                                    class="input w-full @error("tiers.{$tier->id}.{$field}") input-error @enderror"
                                                    min="0"
                                                    inputmode="numeric"
                                                    placeholder="{{ ucfirst($field) }}"
                                                >
                                                @error("tiers.{$tier->id}.{$field}")
                                                    <span class="text-xs text-error">{{ $message }}</span>
                                                @enderror
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="text-sm nexus-text-muted">Changes save everything at once, so review the tiers before submitting.</div>
                    <button type="submit" class="btn btn-success">
                        <x-icon name="o-check" class="size-4" />
                        Save all tiers
                    </button>
                </div>
            </form>
        </x-card>

        <x-card title="Bulk Edit Tier Resources">
            <x-slot:menu>
                <span class="badge badge-primary">Per city updates</span>
            </x-slot:menu>

            <form method="POST" action="{{ route('admin.mmr.bulk-edit-resources') }}" class="space-y-6">
                @csrf

                <div class="grid gap-6 xl:grid-cols-[minmax(0,20rem)_minmax(0,1fr)]">
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold">Select tiers</span>
                            <div class="flex gap-2">
                                <button type="button" class="btn btn-outline btn-sm" id="mmrBulkSelectAll">Select all</button>
                                <button type="button" class="btn btn-outline btn-sm" id="mmrBulkClearAll">Clear</button>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            @foreach($tiers as $tier)
                                <label class="label cursor-pointer justify-start gap-2 rounded-box border border-base-300 px-3 py-2">
                                    <input class="checkbox checkbox-sm mmr-bulk-tier" type="checkbox" name="tier_ids[]" value="{{ $tier->id }}" @checked(in_array($tier->id, old('tier_ids', [])))>
                                    <span class="text-sm">City count {{ $tier->city_count }}</span>
                                </label>
                            @endforeach
                        </div>

                        @error('tier_ids')
                            <div class="text-sm text-error">{{ $message }}</div>
                        @enderror
                        @error('tier_ids.*')
                            <div class="text-sm text-error">{{ $message }}</div>
                        @enderror

                        <div class="text-sm nexus-text-muted">Choose one or more city-count tiers to update together.</div>
                    </div>

                    <div class="space-y-6">
                        @include('admin.mmr.partials.value-fields', ['title' => 'Resources', 'badge' => 'Per city', 'fields' => $resourceFields, 'inputName' => 'resources', 'placeholder' => 'Leave blank'])
                        @include('admin.mmr.partials.value-fields', ['title' => 'Readiness', 'badge' => 'Buildings and slots', 'fields' => $readinessFields, 'inputName' => 'resources', 'placeholder' => 'Leave blank'])
                    </div>
                </div>

                @error('resources')
                    <div class="text-sm text-error">{{ $message }}</div>
                @enderror

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="text-sm nexus-text-muted">Filled fields replace per-city values on the selected tiers.</div>
                    <button type="submit" class="btn btn-primary">
                        <x-icon name="o-check-circle" class="size-4" />
                        Apply Bulk Edit
                    </button>
                </div>
            </form>
        </x-card>

        <x-card title="Resource Weighting">
            <x-slot:menu>
                <span class="badge badge-ghost">Current total: {{ number_format($weightTotal, 2) }}%</span>
            </x-slot:menu>

            <form method="POST" action="{{ route('admin.mmr.weights.update') }}" class="space-y-4">
                @csrf

                @error('weights')
                    <div class="alert alert-warning"><span>{{ $message }}</span></div>
                @enderror

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    @foreach($resourceFields as $resource)
                        <label class="block space-y-2">
                            <span class="flex justify-between text-sm font-medium capitalize">
                                <span>{{ $resource }}</span>
                                <span class="nexus-text-muted">{{ number_format($weights[$resource] ?? 0, 2) }}%</span>
                            </span>
                            <div class="join w-full">
                                <input
                                    type="number"
                                    name="weights[{{ $resource }}]"
                                    class="input join-item w-full @error("weights.{$resource}") input-error @enderror mmr-weight-input"
                                    step="0.01"
                                    min="0"
                                    value="{{ old("weights.{$resource}", $weights[$resource] ?? 0) }}"
                                >
                                <span class="join-item flex items-center border border-base-300 bg-base-200 px-3 text-sm">%</span>
                            </div>
                            @error("weights.{$resource}")
                                <span class="text-xs text-error">{{ $message }}</span>
                            @enderror
                        </label>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="text-sm nexus-text-muted">Adjust weights to emphasize specific resources. The live total updates as you type.</div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="font-semibold" id="mmrWeightTotal">Total: {{ number_format($weightTotal, 2) }}%</span>
                        <button type="submit" class="btn btn-primary btn-sm">
                            <x-icon name="o-adjustments-horizontal" class="size-4" />
                            Save Weights
                        </button>
                    </div>
                </div>
            </form>
        </x-card>

        <x-card id="mmr-assistant-settings" title="MMR Assistant Resource Settings" class="scroll-mt-24">
            <p class="mb-4 text-sm nexus-text-muted">
                Enable or disable specific resources and adjust surcharge values. These affect how resources are priced and whether they are purchasable via MMR Assistant.
            </p>

            <form method="POST" action="{{ route('admin.mmr.assistant.update') }}" class="space-y-4">
                @csrf

                <label class="label cursor-pointer justify-start gap-3">
                    <input class="toggle toggle-primary" type="checkbox" id="mmrEnabledToggle" name="enabled" value="1" @checked(\App\Services\SettingService::getMMRAssistantEnabled())>
                    <span class="">
                        Enable MMR Assistant Globally
                        <span class="badge ml-2 {{ \App\Services\SettingService::getMMRAssistantEnabled() ? 'badge-success' : 'badge-ghost' }}">
                            {{ \App\Services\SettingService::getMMRAssistantEnabled() ? 'Enabled' : 'Disabled' }}
                        </span>
                    </span>
                </label>

                <div class="overflow-x-auto rounded-box border border-base-300">
                    <table class="table table-zebra" data-sortable="false">
                        <thead>
                        <tr>
                            <th>Resource</th>
                            <th>Enabled</th>
                            <th>Surcharge %</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach(\App\Models\MMRSetting::orderBy('resource')->get() as $setting)
                            <tr>
                                <td class="capitalize">{{ $setting->resource }}</td>
                                <td>
                                    <input type="checkbox" class="checkbox checkbox-sm" name="resources[{{ $setting->resource }}][enabled]" value="1" @checked($setting->enabled)>
                                </td>
                                <td>
                                    <input type="number" name="resources[{{ $setting->resource }}][surcharge_pct]" class="input input-sm w-full max-w-32" step="0.01" min="{{ \App\Models\MMRSetting::MIN_SURCHARGE_PCT }}" max="{{ \App\Models\MMRSetting::MAX_SURCHARGE_PCT }}" value="{{ $setting->surcharge_pct }}">
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="submit" class="btn btn-success">
                        <x-icon name="o-check" class="size-4" />
                        Save Settings
                    </button>

                    <div class="flex flex-wrap items-center gap-2">
                        <label class="text-sm nexus-text-muted" for="setAllSurcharge">Set all surcharges to</label>
                        <input type="number" id="setAllSurcharge" class="input input-sm w-28" step="0.01" min="{{ \App\Models\MMRSetting::MIN_SURCHARGE_PCT }}" max="{{ \App\Models\MMRSetting::MAX_SURCHARGE_PCT }}">
                        <button type="button" class="btn btn-outline btn-sm" id="applySurchargeToAll">Apply</button>
                    </div>
                </div>
            </form>
        </x-card>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">Member Resource Totals</h2>
                <p class="text-sm nexus-text-muted">
                    Requirements scale by city count. Resources include on-hand and banked values at the last sign-in; red cells indicate members below the required minimums.
                </p>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="mmrExportCsv">
                <x-icon name="o-arrow-down-tray" class="size-4" />
                Export Resources + Units CSV
            </button>
        </div>

        <x-card>
            <div class="overflow-x-auto rounded-box border border-base-300">
                <table class="table table-zebra mmr-table" id="mmrResourceTable" data-sortable="false">
                    <thead>
                    <tr>
                        <th>Leader</th>
                        <th>Discord</th>
                        <th>City Count</th>
                        @foreach($resourceFields as $resource)
                            <th>{{ ucfirst($resource) }}</th>
                        @endforeach
                        <th>MMR Score</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($nations as $nation)
                        @php
                            $eval = $evaluations[$nation->id] ?? null;
                            $tier = $mmrService->getTierForNation($nation);
                            $signIn = $nation->latestSignIn;
                        @endphp
                        <tr>
                            <td>
                                <a href="https://politicsandwar.com/nation/id={{ $nation->id }}" target="_blank" rel="noopener" class="link link-hover">
                                    {{ $nation->leader_name }}
                                </a>
                            </td>
                            <td>{{ $nation->discord ?: '—' }}</td>
                            <td>{{ $nation->num_cities }}</td>
                            @foreach($resourceFields as $resource)
                                @php
                                    $have = $signIn->$resource;
                                    $required = $tier->$resource * $nation->num_cities;
                                    $meets = $have >= $required;
                                @endphp
                                <td class="{{ ! $meets ? 'bg-error/10 text-error' : ($required === 0 ? 'nexus-text-muted' : '') }}">
                                    <span
                                        class="tooltip tooltip-left cursor-help"
                                        data-tip="Required: {{ number_format($required) }} ({{ number_format($tier->$resource) }} per city)"
                                        tabindex="0"
                                        aria-label="{{ number_format($have) }} available; {{ number_format($required) }} required, {{ number_format($tier->$resource) }} per city"
                                    >
                                        {{ number_format($have) }}
                                    </span>
                                </td>
                            @endforeach
                            <td>
                                @if($eval)
                                    @php
                                        $score = $eval['mmr_score'] ?? 0;
                                        $resourceMet = $eval['meets_resource_requirements'] ?? false;
                                        $unitMet = $eval['meets_unit_requirements'] ?? false;
                                    @endphp
                                    <div class="space-y-2">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold">{{ $score }}%</span>
                                            <span class="badge {{ $resourceMet ? 'badge-success' : 'badge-warning' }}">Resources {{ $resourceMet ? 'OK' : 'Low' }}</span>
                                            <span class="badge {{ $unitMet ? 'badge-success' : 'badge-warning' }}">Units {{ $unitMet ? 'OK' : 'Low' }}</span>
                                        </div>
                                        <progress class="progress {{ $score >= 90 ? 'progress-success' : ($score >= 70 ? 'progress-warning' : 'progress-error') }} h-2 w-full" value="{{ min($score, 100) }}" max="100"></progress>
                                    </div>
                                @else
                                    <span class="nexus-text-muted">N/A</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <div>
            <h2 class="text-lg font-semibold">Member Military Units</h2>
            <p class="text-sm nexus-text-muted">Military minimums are derived from each member’s city count and tier requirements. Red cells indicate under-preparedness.</p>
        </div>

        <x-card>
            <div class="overflow-x-auto rounded-box border border-base-300">
                <table class="table table-zebra mmr-table" id="mmrMilitaryTable" data-sortable="false">
                    <thead>
                    <tr>
                        <th>Leader</th>
                        <th>Discord</th>
                        <th>City Count</th>
                        @foreach($unitFields as $unit)
                            <th>{{ ucfirst($unit) }}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($nations as $nation)
                        @php
                            $signIn = $nation->latestSignIn;
                            $tier = $mmrService->getTierForNation($nation);
                            $required = $mmrService->buildUnitRequirements($tier, $nation->num_cities);
                        @endphp
                        <tr>
                            <td>
                                <a href="https://politicsandwar.com/nation/id={{ $nation->id }}" target="_blank" rel="noopener" class="link link-hover">
                                    {{ $nation->leader_name }}
                                </a>
                            </td>
                            <td>{{ $nation->discord ?: '—' }}</td>
                            <td>{{ $nation->num_cities }}</td>
                            @foreach($unitFields as $unit)
                                @php
                                    $have = $signIn->$unit;
                                    $min = $required[$unit];
                                    $meets = $have >= $min;
                                    
                                    switch($unit)
                                    {
                                        case 'soldiers':
                                            $max = $nation->num_cities * 15000;
                                            break;
                                        case 'tanks':
                                            $max = $nation->num_cities * 1250;
                                            break;
                                        case 'aircraft':
                                            $max = $nation->num_cities * 75;
                                            break;
                                        case 'ships':
                                            $max = $nation->num_cities * 15;
                                            break;
                                        default:
                                            $max = 1;
                                            break;
                                    }
                                @endphp
                                <td class="{{ ! $meets ? 'bg-error/10 text-error' : ($min === 0 ? 'nexus-text-muted' : '') }}">
                                    <span
                                        class="tooltip tooltip-left cursor-help"
                                        data-tip="Required: {{ number_format($min) }}"
                                        tabindex="0"
                                        aria-label="{{ number_format($have) }} available; {{ number_format($min) }} required"
                                    >
                                        {{ number_format($have) }} 
                                    @if ($unit != 'missiles' && $unit != 'nukes' && $unit != 'spies')
                                        ({{ number_format(($have / $max) * 100, 2) }}%)
                                    @endif
                                    </span>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <div class="text-right">
            <a href="#" class="btn btn-outline btn-sm">Back to Top</a>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('codex:page-ready', () => {
            const weightInputs = document.querySelectorAll('.mmr-weight-input');
            const weightTotal = document.getElementById('mmrWeightTotal');

            const updateWeightTotal = () => {
                const total = Array.from(weightInputs).reduce((sum, input) => {
                    const value = parseFloat(input.value);

                    return sum + (Number.isNaN(value) ? 0 : value);
                }, 0);

                if (weightTotal) {
                    weightTotal.textContent = `Total: ${total.toFixed(2)}%`;
                    weightTotal.classList.toggle('text-error', Math.abs(total - 100) > 0.01);
                }
            };

            weightInputs.forEach((input) => input.addEventListener('input', updateWeightTotal));
            updateWeightTotal();

            const surchargeApplyButton = document.getElementById('applySurchargeToAll');
            const surchargeInput = document.getElementById('setAllSurcharge');

            surchargeApplyButton?.addEventListener('click', () => {
                const value = parseFloat(surchargeInput?.value ?? '');
                if (Number.isNaN(value)) {
                    return;
                }

                document.querySelectorAll('input[name$="[surcharge_pct]"]').forEach((input) => {
                    input.value = value.toFixed(2);
                });
            });

            const bulkTierCheckboxes = document.querySelectorAll('.mmr-bulk-tier');
            document.getElementById('mmrBulkSelectAll')?.addEventListener('click', () => {
                bulkTierCheckboxes.forEach((input) => {
                    input.checked = true;
                });
            });

            document.getElementById('mmrBulkClearAll')?.addEventListener('click', () => {
                bulkTierCheckboxes.forEach((input) => {
                    input.checked = false;
                });
            });

            const rangeForm = document.getElementById('mmrRangeForm');
            const rangePreview = document.getElementById('mmrRangePreview');
            const rangeSubmitLabel = document.getElementById('mmrRangeSubmitLabel');
            const rangeTiers = {{ Illuminate\Support\Js::from($tiers) }};
            const maxRangeTiers = {{ \App\Http\Requests\Admin\StoreMMRTierRangeRequest::MAX_TIERS }};

            const updateRangePreview = () => {
                const first = Number(rangeForm.elements.city_from.value);
                const last = Number(rangeForm.elements.city_to.value);

                rangeSubmitLabel.textContent = 'Add tiers';

                if (!first || !last) {
                    rangePreview.textContent = 'City counts that already have a tier are skipped.';
                    return;
                }

                if (last < first) {
                    rangePreview.textContent = 'The last city count must be the same as or higher than the first.';
                    return;
                }

                if (last - first >= maxRangeTiers) {
                    rangePreview.textContent = `Create at most ${maxRangeTiers} tiers at a time.`;
                    return;
                }

                const existing = rangeTiers
                    .map((tier) => Number(tier.city_count))
                    .filter((cityCount) => cityCount >= first && cityCount <= last);
                const newCount = last - first + 1 - existing.length;
                const countLabel = `${newCount} tier${newCount === 1 ? '' : 's'}`;

                rangePreview.textContent = existing.length === 0
                    ? `Adds ${countLabel}.`
                    : `Adds ${countLabel}. Skips city counts that already have one: ${existing.join(', ')}.`;

                if (newCount > 0) {
                    rangeSubmitLabel.textContent = `Add ${countLabel}`;
                }
            };

            if (rangeForm) {
                rangeForm.elements.city_from.addEventListener('input', updateRangePreview);
                rangeForm.elements.city_to.addEventListener('input', updateRangePreview);
                document.getElementById('mmrRangeCopy').addEventListener('change', (event) => {
                    const source = rangeTiers.find((tier) => String(tier.id) === event.target.value);

                    if (!source) {
                        return;
                    }

                    rangeForm.querySelectorAll('[data-mmr-value]').forEach((input) => {
                        input.value = source[input.dataset.mmrValue] ?? 0;
                    });
                });
                updateRangePreview();
            }

            const stripHtml = (value) => {
                const div = document.createElement('div');
                div.innerHTML = String(value ?? '');

                return div.textContent.trim();
            };

            const sanitizeCsvCell = (cell) => {
                const value = String(cell ?? '');

                if (value.startsWith("'")) {
                    return value;
                }

                if (/^[\t\r\n=+\-@]/.test(value) || /^\s+[=+\-@]/.test(value)) {
                    return `'${value}`;
                }

                return value;
            };

            const formatCsvLine = (cells) => {
                return cells.map((cell) => `"${sanitizeCsvCell(cell).replace(/"/g, '""')}"`).join(',');
            };

            const getTableSection = (tableId) => {
                const table = document.getElementById(tableId);
                if (! table) {
                    return { headers: [], rows: [] };
                }

                const headers = Array.from(table.querySelectorAll('thead th')).map((th) => stripHtml(th.innerHTML));
                const rows = Array.from(table.querySelectorAll('tbody tr')).map((row) => {
                    return Array.from(row.children).map((cell) => stripHtml(cell.innerHTML));
                });

                return { headers, rows };
            };

            document.getElementById('mmrExportCsv')?.addEventListener('click', () => {
                const resourceSection = getTableSection('mmrResourceTable');
                const unitSection = getTableSection('mmrMilitaryTable');

                const combinedHeaders = [...resourceSection.headers, ...unitSection.headers.slice(2)];
                const unitRowMap = new Map();

                unitSection.rows.forEach((row) => {
                    unitRowMap.set(`${row[0]}::${row[1]}`, row);
                });

                const combinedRows = resourceSection.rows.map((resourceRow) => {
                    const unitRow = unitRowMap.get(`${resourceRow[0]}::${resourceRow[1]}`) ?? [];

                    return [...resourceRow, ...unitRow.slice(2)];
                });

                const csv = [combinedHeaders, ...combinedRows].map(formatCsvLine).join('\n');
                const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');

                link.href = url;
                link.download = 'mmr-resources-units.csv';
                link.click();

                URL.revokeObjectURL(url);
            });
        });
    </script>
@endpush
