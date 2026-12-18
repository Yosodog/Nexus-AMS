@extends('layouts.main')

@section('content')
    <div class="mx-auto w-full min-w-0">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-2">
                <div class="flex items-center gap-2 text-xs uppercase tracking-wide nexus-text-muted">
                    <span class="badge badge-outline">Account</span>
                    <span class="badge badge-outline">Security</span>
                    <span class="badge badge-outline">Integrations</span>
                </div>
                <h1 class="text-3xl font-bold leading-tight sm:text-4xl">Your settings hub</h1>
                <p class="text-sm text-base-content/70 max-w-2xl">Update your profile, keep credentials fresh, and link external tools. Built to expand as we add new preferences.</p>
            </div>
            <div class="rounded-box bg-base-200/70 px-4 py-3 text-sm flex items-center gap-3">
                <div class="w-2 h-2 bg-success rounded-full shadow-sm"></div>
                <div>
                    <p class="font-semibold">Profile status</p>
                    <p class="text-base-content/70">All systems ready</p>
                </div>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <x-utils.card>
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-lg font-semibold">Account details</h2>
                            <p class="text-sm text-base-content/70">Keep your profile current. Password is optional unless you want to change it.</p>
                        </div>
                        <span class="badge badge-primary badge-outline">Profile</span>
                    </div>

                    <form method="POST" action="{{ route('user.settings.update') }}" class="space-y-6">
                        @csrf

                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="grid gap-2">
                                <label class="label" for="name">
                                    <span class="font-medium">Name</span>
                                    <span class="nexus-text-muted">Visible to your team</span>
                                </label>
                                <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}"
                                       class="input w-full" required>
                                @error('name') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                            </div>

                            <div class="grid gap-2">
                                <label class="label" for="email">
                                    <span class="font-medium">Email</span>
                                    <span class="nexus-text-muted">Used for alerts</span>
                                </label>
                                <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}"
                                       class="input w-full" required>
                                @error('email') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="grid gap-4 md:grid-cols-2">
                            <div class="grid gap-2">
                                <label class="label" for="current_password">
                                    <span class="font-medium">Current password</span>
                                    <span class="nexus-text-muted">Required to change password</span>
                                </label>
                                <input type="password" id="current_password" name="current_password" class="input w-full">
                                @error('current_password') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                            </div>

                            <div class="grid gap-2">
                                <label class="label" for="password">
                                    <span class="font-medium">New password</span>
                                    <span class="nexus-text-muted">Leave blank to keep current</span>
                                </label>
                                <input type="password" id="password" name="password" class="input w-full">
                                @error('password') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                            </div>

                            <div class="grid gap-2">
                                <label class="label" for="password_confirmation">
                                    <span class="font-medium">Confirm new password</span>
                                </label>
                                <input type="password" id="password_confirmation" name="password_confirmation"
                                       class="input w-full">
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-base-200 pt-4">
                            <p class="text-sm text-base-content/70">Review your profile details, then save any changes.</p>
                            <div class="flex items-center gap-3">
                                <button type="reset" class="btn btn-ghost">Reset</button>
                                <button type="submit" class="btn btn-primary">Save changes</button>
                            </div>
                        </div>
                    </form>
                </x-utils.card>

                <x-utils.card>
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-lg font-semibold">Discord notifications</h2>
                            <p class="text-sm text-base-content/70">Choose which updates are sent to your linked Discord account. Maxed war action point alerts are enabled by default; other notifications are opt-in.</p>
                        </div>
                        <span class="badge {{ $discordPrivateNotificationsEnabled ? 'badge-success' : 'badge-ghost' }}">
                            {{ $discordPrivateNotificationsEnabled ? 'Available' : 'Paused' }}
                        </span>
                    </div>

                    @if (! $discordPrivateNotificationsEnabled)
                        <div class="alert alert-info mb-4 text-sm">Private notifications are paused alliance-wide. Your choices will apply when they are enabled.</div>
                    @endif

                    <form method="POST" action="{{ route('user.settings.discord-notifications') }}" class="space-y-3">
                        @csrf
                        @foreach($discordNotificationCategories as $category => $label)
                            <label class="label cursor-pointer justify-between gap-4 rounded-box border border-base-200 px-4 py-3">
                                <span>
                                    {{ $label }}
                                    @if ($category === 'war_map_alerts')
                                        <span class="block text-sm text-base-content/70">Get a DM at 12/12 MAPs in each active war. Another alert is sent only after your MAPs drop and refill.</span>
                                    @endif
                                </span>
                                <input
                                    class="toggle toggle-primary"
                                    type="checkbox"
                                    name="categories[]"
                                    value="{{ $category }}"
                                    @checked($discordNotificationPreferences[$category] ?? false)
                                >
                            </label>
                        @endforeach
                        <button class="btn btn-primary btn-sm" type="submit">Save notification choices</button>
                    </form>
                </x-utils.card>

                <x-utils.card>
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-lg font-semibold">API tokens</h2>
                            <p class="text-sm text-base-content/70">Manage personal access tokens for API requests.</p>
                        </div>
                        <span class="badge badge-outline">
                            {{ $apiTokens->isNotEmpty() ? $apiTokens->count().' tokens' : 'No tokens' }}
                        </span>
                    </div>

                    <div class="space-y-6">
                        @if(session('api-token'))
                            <div class="alert alert-success text-sm">
                                <span>Your new token is ready. Save it now because we will not show it again.</span>
                            </div>
                            <div class="rounded-box bg-base-200 p-4 flex items-center justify-between gap-3">
                                <div class="space-y-1">
                                    <p class="text-xs text-base-content/70">New API token</p>
                                    <p class="font-mono text-sm break-all">{{ session('api-token') }}</p>
                                </div>
                                <button type="button" class="btn btn-outline btn-primary" data-copy-token="{{ session('api-token') }}">
                                    Copy
                                </button>
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center gap-3 text-sm text-base-content/70">
                            <span>Use this token as a Bearer token in the Authorization header when calling the API.</span>
                            <a href="{{ route('user.settings.api-docs') }}" class="link link-primary">View API documentation</a>
                        </div>

                        <div class="rounded-box border border-base-200/60 bg-base-200/40 p-4">
                            <div class="flex items-start gap-3">
                                <div class="mt-1 h-2 w-2 rounded-full bg-info/70"></div>
                                <div class="space-y-1">
                                    <p class="text-sm font-semibold">BK Banking userscript</p>
                                    <p class="text-xs text-base-content/70">Adds a subtle resource bar under the existing PW bar to show your account values.</p>
                                    <a href="https://greasyfork.org/en/scripts/407208-bk-banking"
                                       class="link link-primary text-sm" target="_blank" rel="noopener noreferrer">
                                        Get the script on Greasy Fork
                                    </a>
                                </div>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('user.settings.api-tokens.store') }}" class="space-y-4">
                            @csrf
                            <div class="grid gap-4 md:grid-cols-2">
                                <div class="grid gap-2">
                                    <label class="label" for="token_name">
                                        <span class="font-medium">Token name</span>
                                    </label>
                                    <input type="text" id="token_name" name="name" value="{{ old('name') }}"
                                           class="input w-full" required>
                                    @error('name') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                                </div>

                                <div class="grid gap-2">
                                    <label class="label" for="token_expires_at">
                                        <span class="font-medium">Expires on</span>
                                        <span class="nexus-text-muted">Optional</span>
                                    </label>
                                    <input type="date" id="token_expires_at" name="expires_at"
                                           value="{{ old('expires_at') }}" class="input w-full">
                                    @error('expires_at') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                                </div>

                                <div class="grid gap-2">
                                    <label class="label" for="token_current_password">
                                        <span class="font-medium">Current password</span>
                                        <span class="nexus-text-muted">Required</span>
                                    </label>
                                    <input type="password" id="token_current_password" name="current_password"
                                           class="input w-full" required>
                                    @error('current_password') <p class="mt-1 text-sm text-error">{{ $message }}</p> @enderror
                                </div>
                            </div>

                            <fieldset class="space-y-3" id="token_scopes">
                                <legend class="font-medium">What this token can do</legend>
                                <p class="text-sm text-base-content/70">
                                    Pick only what your tool needs. A token never has more access than your account does.
                                </p>
                                @error('scopes') <p class="text-sm text-error">{{ $message }}</p> @enderror
                                @error('scopes.*') <p class="text-sm text-error">{{ $message }}</p> @enderror

                                @foreach(['member' => 'Your own data', 'staff' => 'Staff tools'] as $audience => $audienceLabel)
                                    @php
                                        $audienceScopes = array_filter($apiScopes, fn (array $scope): bool => $scope['audience'] === $audience);
                                    @endphp
                                    @continue($audienceScopes === [])
                                    <div class="rounded-box border border-base-300 p-4">
                                        <p class="text-sm font-semibold">{{ $audienceLabel }}</p>
                                        @if($audience === 'staff')
                                            <p class="mt-1 text-xs text-base-content/70">
                                                Staff scopes need two-factor authentication on your account. Each endpoint still checks your role permissions on every request.
                                            </p>
                                        @endif
                                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                                            @foreach($audienceScopes as $scopeName => $scope)
                                                <label class="flex cursor-pointer items-start gap-3">
                                                    <input type="checkbox" name="scopes[]" value="{{ $scopeName }}"
                                                           class="checkbox checkbox-sm mt-0.5 {{ ($scope['dangerous'] ?? false) ? 'checkbox-error' : 'checkbox-primary' }}"
                                                           @checked(in_array($scopeName, (array) old('scopes', []), true))>
                                                    <span>
                                                        <span class="block text-sm font-medium">
                                                            {{ $scope['label'] }}
                                                            <code class="ml-1 text-xs text-base-content/60">{{ $scopeName }}</code>
                                                        </span>
                                                        <span class="block text-xs text-base-content/70">{{ $scope['description'] }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </fieldset>

                            <div class="flex flex-wrap items-center gap-3">
                                <button class="btn btn-primary">Create token</button>
                                <span class="text-xs text-base-content/60">Up to {{ $apiMaxTokens }} tokens per account.</span>
                            </div>
                        </form>

                        <div class="divider">Existing tokens</div>

                        @if($apiTokens->isEmpty())
                            <p class="text-sm text-base-content/70">No API tokens created yet.</p>
                        @else
                            <div class="overflow-x-auto">
                                <table class="table table-sm" data-sortable="true">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th data-sortable="false">Created</th>
                                            <th data-sortable="false">Last used</th>
                                            <th data-sortable="false">Expires</th>
                                            <th data-sortable="false"><span class="sr-only">Actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($apiTokens as $token)
                                            <tr>
                                                <td>
                                                    <span class="font-medium">{{ $token->name }}</span>
                                                    <span class="mt-1 flex flex-wrap gap-1">
                                                        @forelse(\App\Support\Api\ApiScopes::describeToken($token) as $tokenScope)
                                                            @if($tokenScope === 'legacy')
                                                                <span class="badge badge-warning badge-xs" title="Created before scopes existed. Works only on the endpoints that existed then. Create a new token to use newer endpoints.">legacy access</span>
                                                            @else
                                                                <span class="badge badge-ghost badge-xs font-mono">{{ $tokenScope }}</span>
                                                            @endif
                                                        @empty
                                                            <span class="badge badge-ghost badge-xs">no scopes</span>
                                                        @endforelse
                                                    </span>
                                                </td>
                                                <td class="text-xs">{{ $token->created_at->diffForHumans() }}</td>
                                                <td class="text-xs">{{ $token->last_used_at?->diffForHumans() ?? 'never' }}</td>
                                                <td class="text-xs">{{ $token->expires_at?->format('Y-m-d') ?? 'never' }}</td>
                                                <td>
                                                    <div class="flex flex-wrap gap-2">
                                                        <form method="POST" action="{{ route('user.settings.api-tokens.regenerate', $token->id) }}" data-confirm="Regenerate this API token? The current token will stop working immediately." data-confirm-title="Regenerate API token?" data-confirm-label="Regenerate token">
                                                            @csrf
                                                            <input type="hidden" name="name" value="{{ $token->name }}">
                                                            <input type="hidden" name="expires_at" value="{{ $token->expires_at?->toDateString() }}">
                                                            <input type="password" name="current_password"
                                                                   class="input input-xs mb-1 w-36"
                                                                   aria-label="Current password to regenerate API token"
                                                                   placeholder="Current password" required>
                                                            <button class="btn btn-xs btn-outline">Regenerate</button>
                                                        </form>
                                                        <form method="POST" action="{{ route('user.settings.api-tokens.revoke', $token->id) }}" data-confirm="Revoke this API token? Any integration using it will lose access immediately." data-confirm-title="Revoke API token?" data-confirm-label="Revoke token" data-confirm-tone="error">
                                                            @csrf
                                                            <input type="password" name="current_password"
                                                                   class="input input-xs mb-1 w-36"
                                                                   aria-label="Current password to revoke API token"
                                                                   placeholder="Current password" required>
                                                            <button class="btn btn-xs btn-outline btn-error">Revoke</button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </x-utils.card>

                <x-utils.card class="scroll-mt-24">
                    <div
                        id="passkeys"
                        class="space-y-4"
                        data-passkey-root
                        data-passkey-options-url="{{ route('passkey.registration-options') }}"
                        data-passkey-submit-url="{{ route('passkey.store') }}"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold">Passkeys</h2>
                                <p class="text-sm text-base-content/70">
                                    Sign in with a device unlock, fingerprint, face recognition, or hardware security key.
                                </p>
                            </div>
                            <span class="badge badge-outline">
                                {{ $passkeys->isEmpty() ? 'No passkeys' : $passkeys->count().' '.str('passkey')->plural($passkeys->count()) }}
                            </span>
                        </div>

                        @if(session('status') === 'passkey-registered')
                            <div class="alert alert-success items-start text-sm" role="status">
                                <span>The passkey was added and is ready for sign-in.</span>
                            </div>
                        @endif

                        @if(session('status') === 'passkey-deleted')
                            <div class="alert alert-success items-start text-sm" role="status">
                                <span>The passkey was removed.</span>
                            </div>
                        @endif

                        <div
                            class="alert items-start text-sm"
                            data-passkey-status
                            aria-live="polite"
                            aria-atomic="true"
                            hidden
                        ></div>

                        <div class="rounded-box border border-base-300 bg-base-200/50 p-4">
                            <p class="text-sm">
                                Passkeys are optional. You can keep using your password and other sign-in methods.
                            </p>
                            <p class="mt-2 text-xs text-base-content/70">
                                Give each passkey a name you will recognize later. Do not include passwords, recovery codes, or other secrets in the name.
                            </p>
                            <p class="mt-2 text-xs text-base-content/70">
                                A passkey uses your device's security check, so you will not be asked for a separate code. If the alliance requires an authenticator app, you must still set one up before using sensitive tools.
                            </p>
                        </div>

                        <p class="text-sm text-base-content/70" data-passkey-unsupported hidden>
                            This browser cannot add a passkey. You can still review or revoke existing passkeys and use your other sign-in methods.
                        </p>

                        <noscript>
                            <p class="text-sm text-base-content/70">
                                You need JavaScript enabled to add a passkey. Existing passwords and recovery methods are unaffected.
                            </p>
                        </noscript>

                        @if($hasRecentAuthentication)
                            <form
                                class="grid gap-3 rounded-box border border-base-300 p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end"
                                data-passkey-register
                                data-passkey-supported-control
                                novalidate
                                hidden
                            >
                                <x-auth.field
                                    id="passkey-name"
                                    name="passkey_name"
                                    label="Passkey name"
                                    hint="For example: Personal MacBook or YubiKey 5."
                                >
                                    <input
                                        type="text"
                                        id="passkey-name"
                                        name="passkey_name"
                                        class="input w-full"
                                        maxlength="255"
                                        autocomplete="off"
                                        data-passkey-name
                                        required
                                    >
                                </x-auth.field>

                                <button type="submit" class="btn btn-primary" data-passkey-register-button>
                                    <span class="loading loading-spinner loading-sm" data-async-button-spinner hidden aria-hidden="true"></span>
                                    <span data-async-button-label>Add passkey</span>
                                </button>
                            </form>
                        @else
                            <div class="alert alert-info items-start text-sm">
                                <div class="space-y-2">
                                    <p>Confirm your password or an existing passkey before adding or revoking passkeys.</p>
                                    <a
                                        class="btn btn-sm btn-outline"
                                        href="{{ route('password.confirm', ['return_to' => 'passkeys']) }}"
                                    >
                                        Confirm identity to manage passkeys
                                    </a>
                                </div>
                            </div>
                        @endif

                        <div class="divider">Registered passkeys</div>

                        @if($passkeys->isEmpty())
                            <div class="rounded-box border border-dashed border-base-300 p-5 text-sm text-base-content/70">
                                No passkeys are registered. Add one only on a device or authenticator you control.
                            </div>
                        @else
                            <div class="space-y-3">
                                @foreach($passkeys as $passkey)
                                    <article class="rounded-box border border-base-300 p-4">
                                        <div class="flex flex-wrap items-start justify-between gap-4">
                                            <div class="min-w-0 space-y-2">
                                                <div>
                                                    <h3 class="break-words font-semibold">{{ $passkey->name }}</h3>
                                                    @if($passkey->authenticator)
                                                        <p class="text-xs text-base-content/70">
                                                            Sign-in method: {{ $passkey->authenticator }}
                                                        </p>
                                                    @endif
                                                </div>

                                                <dl class="grid gap-2 text-xs sm:grid-cols-2 sm:gap-4">
                                                    <div>
                                                        <dt class="font-medium text-base-content">Created</dt>
                                                        <dd class="text-base-content/70">
                                                            <x-time.display
                                                                :value="$passkey->created_at"
                                                                label="Passkey created"
                                                                :show-exact="true"
                                                            />
                                                        </dd>
                                                    </div>
                                                    <div>
                                                        <dt class="font-medium text-base-content">Last used</dt>
                                                        <dd class="text-base-content/70">
                                                            <x-time.display
                                                                :value="$passkey->last_used_at"
                                                                label="Passkey last used"
                                                                fallback="Never used"
                                                                :show-exact="true"
                                                            />
                                                        </dd>
                                                    </div>
                                                </dl>
                                            </div>

                                            @if($hasRecentAuthentication)
                                                <form
                                                    method="POST"
                                                    action="{{ route('passkey.destroy', $passkey) }}"
                                                    data-confirm="Revoke this passkey? It will stop working for sign-in immediately."
                                                    data-confirm-title="Revoke passkey?"
                                                    data-confirm-label="Revoke passkey"
                                                    data-confirm-tone="error"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline btn-error btn-sm">
                                                        Revoke
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </x-utils.card>

                <x-utils.card>
                    <div class="flex items-start justify-between gap-3 mb-3">
                        <div>
                            <h2 class="text-lg font-semibold">Multi-factor authentication</h2>
                            <p class="text-sm text-base-content/70">Protect your account with a time-based one-time password and recovery codes.</p>
                        </div>
                        <span class="badge badge-outline">
                            {{ $user->hasEnabledTwoFactorAuthentication() ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>

                    @if($mfaRequiredForAllUsers || ($mfaRequiredForAdmins && $user->is_admin))
                        <div class="alert alert-warning mb-4">
                            <span>MFA is required for your account by an administrator policy.</span>
                        </div>
                    @endif

                    <x-contextual-help title="How MFA and recovery codes protect this account" owner="Security policy" class="mb-4">
                        <x-slot:why>
                            MFA adds a code from a separate device after your password. Recovery codes are single-use substitutes intended only for losing access to that authenticator.
                        </x-slot:why>
                        <x-slot:next>
                            Store recovery codes somewhere private and separate from your password. Before disabling or replacing MFA, confirm that you can still sign in and that your recovery information is current.
                        </x-slot:next>
                        <x-slot:timing>
                            Credential changes take effect only after the server confirms the request. Existing sign-in requirements remain in place until confirmation succeeds.
                        </x-slot:timing>
                        <x-slot:support>
                            If all authenticators and recovery codes are lost, stop retrying and contact an administrator through the alliance's verified support path.
                        </x-slot:support>
                    </x-contextual-help>

                    @if (session('status') === 'two-factor-authentication-enabled')
                        <div class="alert alert-info mb-4">
                            <span>Finish MFA setup by scanning the QR code and confirming your authenticator code.</span>
                        </div>
                    @endif

                    @if (session('status') === 'two-factor-authentication-confirmed')
                        <div class="alert alert-success mb-4">
                            <span>MFA has been enabled for your account.</span>
                        </div>
                    @endif

                    @if (session('status') === 'two-factor-authentication-disabled')
                        <div class="alert alert-info mb-4">
                            <span>MFA has been disabled for your account.</span>
                        </div>
                    @endif

                    @php
                        $isPendingMfaSetup = $user->two_factor_secret && ! $user->two_factor_confirmed_at;
                        $shouldShowMfaSecrets = $isPendingMfaSetup || session('show-mfa-secrets', false);
                    @endphp

                    <div class="space-y-4">
                        @if(! $user->hasEnabledTwoFactorAuthentication())
                            <div class="rounded-box bg-base-200/70 p-4 space-y-3">
                                <p class="text-sm text-base-content/70">
                                    Enable MFA to require a 6-digit code from your authenticator app when signing in.
                                </p>
                                <form method="POST" action="{{ url('/user/two-factor-authentication') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-primary btn-sm">Enable MFA</button>
                                </form>
                            </div>
                        @endif

                        @if($user->two_factor_secret && ! $shouldShowMfaSecrets)
                            <div class="rounded-box bg-base-200/70 p-4 space-y-3">
                                <p class="text-sm text-base-content/70">
                                    QR code, setup key, and recovery codes are hidden by default.
                                </p>
                                <a href="{{ route('user.settings.mfa-secrets') }}" class="btn btn-outline btn-sm">
                                    Reveal MFA secrets
                                </a>
                            </div>
                        @endif

                        @if($user->two_factor_secret && $shouldShowMfaSecrets)
                            <div class="rounded-box bg-base-200/70 p-4 space-y-3">
                                @if(! $user->two_factor_confirmed_at)
                                    <p class="text-sm font-medium">Scan this QR code, then confirm MFA with a valid code.</p>
                                @else
                                    <p class="text-sm font-medium">MFA is enabled. Keep this secret information private.</p>
                                @endif

                                <div class="overflow-auto">
                                    {!! $user->twoFactorQrCodeSvg() !!}
                                </div>

                                <p class="text-xs text-base-content/70">
                                    Setup key: <span class="font-mono">{{ decrypt($user->two_factor_secret) }}</span>
                                </p>

                                @if($user->two_factor_confirmed_at)
                                    <p class="text-xs text-base-content/70">This sensitive data will be hidden again when you refresh this page.</p>
                                @endif
                            </div>
                        @endif

                        @if($user->two_factor_secret && ! $user->two_factor_confirmed_at)
                            <form method="POST" action="{{ url('/user/confirmed-two-factor-authentication') }}" class="space-y-3">
                                @csrf
                                <div class="grid gap-2 max-w-sm">
                                    <label class="label" for="two_factor_code">
                                        <span class="font-medium">Authenticator code</span>
                                    </label>
                                    <input
                                        type="text"
                                        id="two_factor_code"
                                        name="code"
                                        class="input"
                                        inputmode="numeric"
                                        autocomplete="one-time-code"
                                        placeholder="123456"
                                        required
                                    >
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">Confirm MFA</button>
                            </form>
                        @endif

                        @if($user->hasEnabledTwoFactorAuthentication() && $shouldShowMfaSecrets)
                            <div class="rounded-box bg-base-200/70 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <p class="text-sm font-medium">Recovery codes</p>
                                    <form method="POST" action="{{ url('/user/two-factor-recovery-codes') }}">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm">Regenerate codes</button>
                                    </form>
                                </div>

                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach($user->recoveryCodes() as $recoveryCode)
                                        <code class="rounded bg-base-100 px-2 py-1 text-xs">{{ $recoveryCode }}</code>
                                    @endforeach
                                </div>
                            </div>
                        @elseif($user->hasEnabledTwoFactorAuthentication())
                            <div class="rounded-box bg-base-200/70 p-4 space-y-3">
                                <p class="text-sm text-base-content/70">Recovery codes are hidden until you reveal MFA secrets.</p>
                                <a href="{{ route('user.settings.mfa-secrets') }}" class="btn btn-outline btn-sm">
                                    Reveal recovery codes
                                </a>
                            </div>
                        @endif

                        @if($user->hasEnabledTwoFactorAuthentication())
                            <div class="rounded-box bg-base-200/70 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-medium">Trusted devices</p>
                                        <p class="text-xs text-base-content/70">Trusted devices can skip MFA for 14 days.</p>
                                    </div>
                                    @if($trustedDevices->isNotEmpty())
                                        <form method="POST" action="{{ route('user.settings.trusted-devices.revoke-all') }}" data-confirm="Revoke every trusted device? All browsers will need MFA again." data-confirm-title="Revoke all trusted devices?" data-confirm-label="Revoke all" data-confirm-tone="error">
                                            @csrf
                                            <button type="submit" class="btn btn-outline btn-error btn-sm">Revoke all</button>
                                        </form>
                                    @endif
                                </div>

                                @if($trustedDevices->isEmpty())
                                    <p class="text-sm text-base-content/70">No trusted devices.</p>
                                @else
                                    <div class="space-y-2">
                                        @foreach($trustedDevices as $trustedDevice)
                                            <div class="rounded bg-base-100 p-3">
                                                <div class="flex flex-wrap items-start justify-between gap-2">
                                                    <div class="space-y-1">
                                                        <p class="text-sm font-medium">
                                                            {{ \Illuminate\Support\Str::limit($trustedDevice->user_agent ?? 'Unknown browser', 80) }}
                                                        </p>
                                                        <p class="text-xs text-base-content/70">
                                                            Last used {{ $trustedDevice->last_used_at?->diffForHumans() ?? 'never' }}.
                                                            Expires {{ $trustedDevice->expires_at->diffForHumans() }}.
                                                        </p>
                                                        @if($currentTrustedTokenHash && hash_equals($trustedDevice->token_hash, $currentTrustedTokenHash))
                                                            <span class="badge badge-sm badge-primary">Current browser</span>
                                                        @endif
                                                    </div>

                                                    <form method="POST" action="{{ route('user.settings.trusted-devices.revoke', $trustedDevice) }}" data-confirm="Revoke trust for this device? It will need MFA on its next protected sign-in." data-confirm-title="Revoke trusted device?" data-confirm-label="Revoke device" data-confirm-tone="error">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline btn-error btn-xs">Revoke</button>
                                                    </form>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <form method="POST" action="{{ url('/user/two-factor-authentication') }}" data-confirm="Disable multi-factor authentication? This reduces sign-in protection and removes the current recovery setup." data-confirm-title="Disable MFA?" data-confirm-label="Disable MFA" data-confirm-tone="error">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline btn-error btn-sm">Disable MFA</button>
                            </form>
                        @endif
                    </div>
                </x-utils.card>
            </div>

            <div class="space-y-6">
                <x-utils.card>
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-lg font-semibold">Discord</h2>
                            <p class="text-sm text-base-content/70">Link Discord so the app can verify you and send the right alerts.</p>
                        </div>
                        <span class="badge badge-outline">{{ $discordAccount ? 'Connected' : 'Not linked' }}</span>
                    </div>

                    @if($discordAccount)
                        <div class="rounded-box bg-base-200/70 p-4">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="font-semibold text-lg">{{ $discordAccount->discord_username }}</p>
                                    <p class="text-sm text-base-content/70">ID: {{ $discordAccount->discord_id }}</p>
                                    <p class="text-xs text-base-content/70">Linked {{ optional($discordAccount->linked_at)->diffForHumans() ?? 'recently' }}</p>
                                </div>
                                <form method="POST" action="{{ route('discord.unlink') }}">
                                    @csrf
                                    <button class="btn btn-outline btn-error">Unlink</button>
                                </form>
                            </div>
                        </div>
                    @else
                        <div class="space-y-4">
                            <div class="alert alert-info">
                                <div>
                                    <h3 class="font-semibold text-base">Link your Discord</h3>
                                    <p class="text-sm">{{ $discordVerificationRequired ? 'Discord verification is required after your in-game verification.' : 'Discord linking is optional. Link it to receive alerts and use Discord tools.' }}</p>
                                </div>
                            </div>

                            <div class="rounded-box bg-base-200 p-4 flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-xs text-base-content/70">Verification token</p>
                                    <p class="font-mono text-lg">{{ $discordVerificationToken }}</p>
                                </div>
                                <button type="button" class="btn btn-outline btn-primary" data-copy-token="{{ $discordVerificationToken }}">
                                    Copy
                                </button>
                            </div>

                            <p class="text-sm text-base-content/70">
                                In Discord, type <span class="font-mono bg-base-200 px-2 py-1 rounded">/verify</span>, select the command, then paste the verification token above into the <span class="font-mono">code</span> field.
                            </p>

                            <div class="flex flex-wrap gap-3">
                                <form method="POST" action="{{ route('discord.token.regenerate') }}">
                                    @csrf
                                    <button class="btn btn-outline">Regenerate token</button>
                                </form>
                                <a href="{{ route('discord.verify.show') }}" class="btn btn-link">Open verification page</a>
                            </div>
                        </div>
                    @endif
                </x-utils.card>

                <x-utils.card>
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1">
                            <h3 class="text-lg font-semibold">Shortcuts</h3>
                            <p class="text-sm text-base-content/70">Use these shortcuts to return to your dashboard or manage Discord verification.</p>
                        </div>
                    </div>
                    <div class="mt-4 grid gap-3">
                        <a href="{{ route('user.dashboard') }}" class="btn btn-outline btn-sm justify-start">Back to dashboard</a>
                        <a href="{{ route('discord.verify.show') }}" class="btn btn-outline btn-sm justify-start">Open Discord verification</a>
                    </div>
                </x-utils.card>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-copy-token]').forEach((button) => {
                button.addEventListener('click', async () => {
                    const token = button.getAttribute('data-copy-token');

                    try {
                        if (navigator.clipboard?.writeText) {
                            await navigator.clipboard.writeText(token);
                        } else {
                            const textarea = document.createElement('textarea');
                            textarea.value = token;
                            textarea.setAttribute('readonly', 'readonly');
                            textarea.style.position = 'absolute';
                            textarea.style.left = '-9999px';
                            document.body.appendChild(textarea);
                            textarea.select();
                            document.execCommand('copy');
                            document.body.removeChild(textarea);
                        }

                        const originalText = button.innerText;
                        button.innerText = 'Copied!';
                        setTimeout(() => {
                            button.innerText = originalText;
                        }, 1500);
                    } catch (error) {
                        console.error('Could not copy token', error);
                    }
                });
            });
        });
    </script>
@endpush
