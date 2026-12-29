@php
    $apiModeLabels = [
        'enabled' => ['On', 'badge-success'],
        'read_only' => ['Read-only', 'badge-warning'],
        'disabled' => ['Off', 'badge-ghost'],
    ];
    [$apiModeLabel, $apiModeClass] = $apiModeLabels[$apiTokenAccessMode];
@endphp
<div class="mb-5">
    <h2 class="nexus-section-title">API access</h2>
    <p class="mt-1 max-w-3xl text-sm text-base-content/70">
        Controls what members and staff can do with personal access tokens. These settings can only be changed here, never through the API.
        <a href="{{ route('user.settings.api-docs') }}" class="link link-primary">View the API documentation</a>
    </p>
</div>

<div class="nexus-panel divide-y divide-base-300 overflow-hidden">
    <x-admin.settings-disclosure
        id="api-access"
        title="API tokens"
        description="Turn token access on, read-only or off, and decide whether tokens may reach dangerous bank endpoints."
        :status="$apiDangerousEndpointsEnabled ? $apiModeLabel.' · dangerous endpoints on' : $apiModeLabel"
        :status-class="$apiDangerousEndpointsEnabled ? 'badge-error' : $apiModeClass"
        :open="$errors->hasAny(['api_token_access_mode', 'api_dangerous_endpoints_enabled', 'current_password'])"
    >
        <form method="POST" action="{{ route('admin.settings.api-access') }}" class="max-w-2xl space-y-6">
            @csrf

            <fieldset class="space-y-3">
                <legend class="text-sm font-medium">Token access</legend>
                @foreach([
                    'enabled' => ['On', 'Tokens can read and write, within their scopes and the owner\'s permissions.'],
                    'read_only' => ['Read-only', 'Tokens can read data but every change is refused.'],
                    'disabled' => ['Off', 'Every request made with a token is refused. The website keeps working.'],
                ] as $modeValue => [$modeTitle, $modeHelp])
                    <label class="flex cursor-pointer items-start gap-3">
                        <input type="radio" class="radio radio-primary radio-sm mt-0.5" name="api_token_access_mode"
                               value="{{ $modeValue }}" @checked(old('api_token_access_mode', $apiTokenAccessMode) === $modeValue)>
                        <span>
                            <span class="block text-sm font-semibold">{{ $modeTitle }}</span>
                            <span class="block text-sm text-base-content/70">{{ $modeHelp }}</span>
                        </span>
                    </label>
                @endforeach
                @error('api_token_access_mode') <p class="text-sm text-error">{{ $message }}</p> @enderror
            </fieldset>

            <div class="rounded-box border border-error/40 bg-error/5 p-4">
                <input type="hidden" name="api_dangerous_endpoints_enabled" value="0">
                <label class="flex cursor-pointer items-start gap-3">
                    <input class="toggle toggle-error mt-0.5" type="checkbox" id="apiDangerousEndpointsEnabled"
                           name="api_dangerous_endpoints_enabled" value="1"
                           @checked(old('api_dangerous_endpoints_enabled', $apiDangerousEndpointsEnabled))>
                    <span>
                        <span class="block font-semibold">Enable dangerous API endpoints</span>
                        <span class="mt-1 block text-sm text-base-content/70">
                            Lets staff tokens approve withdrawals, grants, loans, war aid and rebuilding, send manual disbursements, add to or subtract from account balances, refund transactions, move offshore funds, edit loans, and change payroll, direct deposit tax rates and alliance market prices.
                            A leaked token with this access can empty the bank. The token must also carry the
                            <code>{{ config('api.dangerous_scope') }}</code> scope, and its owner must hold the same role permission the admin page requires.
                        </span>
                    </span>
                </label>
                @error('api_dangerous_endpoints_enabled') <p class="mt-2 text-sm text-error">{{ $message }}</p> @enderror
            </div>

            <label class="block max-w-sm space-y-2">
                <span class="text-sm font-medium">Current password</span>
                <input type="password" class="input w-full" name="current_password" autocomplete="current-password" required>
                @error('current_password') <span class="block text-sm text-error">{{ $message }}</span> @enderror
            </label>

            <button class="btn btn-primary" type="submit">Save API access</button>
        </form>
    </x-admin.settings-disclosure>
</div>
