@extends('layouts.main')

@php
    $methodClasses = [
        'GET' => 'badge-info',
        'POST' => 'badge-success',
        'PUT' => 'badge-warning',
        'PATCH' => 'badge-warning',
        'DELETE' => 'badge-error',
    ];
    $json = fn (mixed $value): string => json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $prose = fn (string $text): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString(
        preg_replace('/`([^`]+)`/', '<code>$1</code>', e($text))
    );
    $modeLabels = [
        'enabled' => ['Tokens can read and write', 'badge-success'],
        'read_only' => ['Tokens are read-only right now', 'badge-warning'],
        'disabled' => ['Tokens are turned off right now', 'badge-error'],
    ];
    [$modeLabel, $modeClass] = $modeLabels[$tokenAccessMode];
    $errorCodes = [
        ['401', 'unauthenticated', 'The token is missing, wrong, expired or revoked, or its account was disabled.', 'Create a new token in settings.'],
        ['403', 'scope_missing', 'The token does not carry the scope this endpoint needs. The response names it in required_scope.', 'Create a token that includes that scope.'],
        ['403', 'forbidden', 'Your account does not hold the role permission for this staff endpoint, or the record is not yours.', 'Ask an administrator for the permission.'],
        ['403', 'account_unverified', 'The account has not verified its nation yet.', 'Finish verification on the website.'],
        ['403', 'discord_unverified', 'This site requires a linked Discord account.', 'Link Discord on the website.'],
        ['403', 'api_read_only', 'An administrator has set tokens to read-only.', 'Only GET requests work until it is lifted.'],
        ['403', 'api_disabled', 'An administrator has turned tokens off.', 'Nothing works with a token until it is lifted.'],
        ['403', 'dangerous_endpoints_disabled', 'The endpoint is a dangerous one and they are switched off.', 'An administrator enables them in admin settings.'],
        ['400', 'idempotency_key_required', 'The endpoint needs an Idempotency-Key header.', 'Send a unique value per attempt.'],
        ['409', 'idempotency_in_progress', 'A request with the same key is still running.', 'Wait, then retry with the same key.'],
        ['422', 'idempotency_key_reused', 'The key was already used with a different request body.', 'Use a new key for a new request.'],
        ['422', 'request_rejected', 'The request was understood but a rule refused it. The message says why.', 'Fix what the message describes.'],
        ['422', '(validation)', 'A field is missing or invalid. The errors object lists each field.', 'Fix the listed fields.'],
        ['404', '(not found)', 'The record does not exist, or it is not yours to see.', 'Check the ID.'],
        ['429', 'rate_limited', 'Too many requests.', 'Wait for the seconds in the Retry-After header.'],
        ['503', 'game_api_unavailable', 'The Politics & War API is down, so actions that depend on it are paused.', 'Retry later. Reads keep working.'],
    ];
@endphp

@section('content')
    <div class="mx-auto w-full min-w-0 max-w-7xl space-y-8" data-api-docs>
        <header class="rounded-lg border border-primary/30 bg-base-100 p-6 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2 text-xs uppercase tracking-wide nexus-text-muted">
                        <span class="badge badge-outline">API v1</span>
                        <span class="badge badge-outline">{{ $endpointCount }} endpoints</span>
                        <span class="badge badge-outline">JSON</span>
                    </div>
                    <h1 class="text-3xl font-bold leading-tight sm:text-4xl">{{ config('app.name') }} API</h1>
                    <p class="max-w-2xl text-sm text-base-content/70">
                        Build your own tools on top of {{ config('app.name') }}: spreadsheets, bots, dashboards, browser scripts.
                        Almost everything you can do on the website, you can do here with a personal access token.
                    </p>
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-base-content/70">Base URL</span>
                        <code class="rounded bg-base-200 px-2 py-1 font-mono text-sm" data-api-base-url>{{ $baseUrl }}</code>
                        <button type="button" class="btn btn-ghost btn-xs" data-api-copy="{{ $baseUrl }}">Copy</button>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('user.settings') }}#token_scopes" class="btn btn-primary btn-sm">Create a token</a>
                    <a href="{{ route('user.settings.api-docs.openapi') }}" class="btn btn-outline btn-sm">Download OpenAPI</a>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                <span class="text-base-content/70">This site:</span>
                <span class="badge {{ $modeClass }} badge-sm">{{ $modeLabel }}</span>
                <span class="badge {{ $dangerousEndpointsEnabled ? 'badge-error' : 'badge-ghost' }} badge-sm">
                    Dangerous endpoints {{ $dangerousEndpointsEnabled ? 'on' : 'off' }}
                </span>
            </div>
        </header>

        <div class="grid gap-8 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <nav class="hidden lg:block" aria-label="API documentation sections">
                <div class="sticky top-24 max-h-[calc(100vh-7rem)] space-y-4 overflow-y-auto pr-2 text-sm">
                    <div>
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide nexus-text-muted">Start here</p>
                        <ul class="space-y-1">
                            <li><a class="link link-hover" href="#quick-start">Quick start</a></li>
                            <li><a class="link link-hover" href="#authentication">Authentication</a></li>
                            <li><a class="link link-hover" href="#scopes">Scopes</a></li>
                            <li><a class="link link-hover" href="#permissions">Permissions</a></li>
                            <li><a class="link link-hover" href="#rate-limits">Rate limits</a></li>
                            <li><a class="link link-hover" href="#responses">Responses and errors</a></li>
                            <li><a class="link link-hover" href="#pagination">Pagination</a></li>
                            <li><a class="link link-hover" href="#idempotency">Safe retries</a></li>
                            <li><a class="link link-hover" href="#dangerous">Dangerous endpoints</a></li>
                        </ul>
                    </div>
                    @foreach (['member' => 'Your own data', 'staff' => 'Staff tools'] as $audience => $audienceLabel)
                        @php
                            $audienceSections = $sections->where('audience', $audience);
                        @endphp
                        @continue($audienceSections->isEmpty())
                        <div>
                            <p class="mb-2 text-xs font-semibold uppercase tracking-wide nexus-text-muted">{{ $audienceLabel }}</p>
                            <ul class="space-y-1">
                                @foreach ($audienceSections as $section)
                                    <li>
                                        <a class="link link-hover flex items-center justify-between gap-2" href="#section-{{ $section['key'] }}">
                                            <span>{{ $section['title'] }}</span>
                                            <span class="text-xs text-base-content/50">{{ count($section['endpoints']) }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </nav>

            <div class="min-w-0 space-y-10">
                <section id="quick-start" class="scroll-mt-24 space-y-4">
                    <h2 class="text-2xl font-semibold">Quick start</h2>
                    <ol class="grid gap-4 md:grid-cols-3">
                        <li class="rounded-box border border-base-300 bg-base-100 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Step 1</p>
                            <p class="mt-1 font-semibold">Create a token</p>
                            <p class="mt-1 text-sm text-base-content/70">
                                Go to <a class="link link-primary" href="{{ route('user.settings') }}#token_scopes">Settings → API tokens</a>,
                                tick the scopes your tool needs, and copy the token. It is shown once.
                            </p>
                        </li>
                        <li class="rounded-box border border-base-300 bg-base-100 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Step 2</p>
                            <p class="mt-1 font-semibold">Check it works</p>
                            <p class="mt-1 text-sm text-base-content/70">
                                Call <code>GET /token</code>. It needs no scope and tells you what the token can do.
                            </p>
                        </li>
                        <li class="rounded-box border border-base-300 bg-base-100 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Step 3</p>
                            <p class="mt-1 font-semibold">Call an endpoint</p>
                            <p class="mt-1 text-sm text-base-content/70">
                                Pick one from the reference below. Every endpoint shows its scope, a copyable request and an example response.
                            </p>
                        </li>
                    </ol>

                    <div class="rounded-box border border-base-300 bg-base-100 p-4">
                        <label class="block space-y-2">
                            <span class="block text-sm font-medium">Paste a token to fill in every example on this page</span>
                            <input type="password" class="input w-full max-w-xl font-mono" autocomplete="off" spellcheck="false"
                                   placeholder="YOUR_TOKEN" data-api-token-input>
                            <span class="block text-xs text-base-content/60">
                                It stays in this browser tab only. It is not saved or sent anywhere until you run a request yourself.
                            </span>
                        </label>
                        <div class="mt-4" data-api-sample-group>
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <span class="text-sm font-medium">Your first request</span>
                                <button type="button" class="btn btn-ghost btn-xs" data-api-copy-sample>Copy</button>
                            </div>
                            <pre class="overflow-x-auto rounded bg-base-200 p-3 text-xs"><code data-api-sample>curl "{{ $baseUrl }}/token" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"</code></pre>
                        </div>
                    </div>
                </section>

                <section id="authentication" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Authentication</h2>
                    <p class="text-sm text-base-content/80">
                        Send the token in the <code>Authorization</code> header on every request: <code>Authorization: Bearer YOUR_TOKEN</code>.
                        Treat it like a password. Anyone who has it can act as you, within the token's scopes.
                    </p>
                    <ul class="list-disc space-y-1 pl-5 text-sm text-base-content/80">
                        <li>A token stops working the moment it is revoked, it expires, your password changes, or your account is disabled.</li>
                        <li>You can hold up to {{ config('api.max_tokens_per_user') }} tokens. Make one per tool so you can revoke them separately.</li>
                        <li>Tokens created before scopes existed are marked <span class="badge badge-warning badge-xs">legacy access</span> in settings. They keep working on the endpoints that existed then. Create a new token to use anything newer.</li>
                    </ul>
                </section>

                <section id="scopes" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Scopes</h2>
                    <p class="text-sm text-base-content/80">
                        A scope is one area a token may touch. You choose them when creating the token. <code>:read</code> scopes only read; <code>:write</code> scopes change things.
                        A request to an endpoint whose scope the token lacks is refused with <code>scope_missing</code>.
                    </p>
                    <div class="overflow-x-auto rounded-box border border-base-300">
                        <table class="table table-sm">
                            <thead>
                                <tr><th>Scope</th><th>What it allows</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($scopes as $scopeName => $scope)
                                    <tr>
                                        <td class="whitespace-nowrap align-top">
                                            <code class="font-mono text-xs">{{ $scopeName }}</code>
                                            @if ($scope['audience'] === 'staff') <span class="badge badge-outline badge-xs">staff</span> @endif
                                            @if ($scope['dangerous'] ?? false) <span class="badge badge-error badge-xs">dangerous</span> @endif
                                        </td>
                                        <td class="text-sm text-base-content/80">{{ $scope['description'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <section id="permissions" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Permissions</h2>
                    <p class="text-sm text-base-content/80">
                        A token can never do more than its owner. Every request is checked the same way the website checks it:
                    </p>
                    <ol class="list-decimal space-y-1 pl-5 text-sm text-base-content/80">
                        <li>The token is valid and its account is verified and not disabled.</li>
                        <li>The token carries the endpoint's scope.</li>
                        <li>For your own data, the record belongs to you. Asking for someone else's account returns 403 or 404.</li>
                        @if ($isStaff)
                            <li>For staff endpoints, your account is an administrator and currently holds the role permission shown on the endpoint. Losing the role cuts off the token on the next request.</li>
                        @endif
                    </ol>
                </section>

                <section id="rate-limits" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Rate limits</h2>
                    <p class="text-sm text-base-content/80">
                        Limits are counted per account, across all of your tokens, so extra tokens do not raise them.
                    </p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="rounded-box border border-base-300 bg-base-100 p-4">
                            <p class="text-2xl font-semibold">{{ $rateLimits['token_per_minute'] }}</p>
                            <p class="text-sm text-base-content/70">requests per minute</p>
                        </div>
                        <div class="rounded-box border border-base-300 bg-base-100 p-4">
                            <p class="text-2xl font-semibold">{{ $rateLimits['token_writes_per_minute'] }}</p>
                            <p class="text-sm text-base-content/70">changes (non-GET) per minute</p>
                        </div>
                        <div class="rounded-box border border-base-300 bg-base-100 p-4">
                            <p class="text-2xl font-semibold">429</p>
                            <p class="text-sm text-base-content/70">status when you go over</p>
                        </div>
                    </div>
                    <ul class="list-disc space-y-1 pl-5 text-sm text-base-content/80">
                        <li>Every response carries <code>X-RateLimit-Limit</code> and <code>X-RateLimit-Remaining</code>. A 429 also carries <code>Retry-After</code> in seconds.</li>
                        <li>Some endpoints have a tighter limit of their own, shared with the website. It is shown on the endpoint.</li>
                    </ul>
                </section>

                <section id="responses" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Responses and errors</h2>
                    <p class="text-sm text-base-content/80">
                        Success responses put the result under <code>data</code>. Errors always have a human <code>message</code> and usually a stable <code>code</code> your tool can switch on.
                        A few older endpoints return their original shape; their examples show it.
                    </p>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <p class="mb-1 text-sm font-medium">Success</p>
                            <pre class="overflow-x-auto rounded bg-base-200 p-3 text-xs"><code>{{ $json(['data' => ['id' => 12, 'name' => 'Main']]) }}</code></pre>
                        </div>
                        <div>
                            <p class="mb-1 text-sm font-medium">Error</p>
                            <pre class="overflow-x-auto rounded bg-base-200 p-3 text-xs"><code>{{ $json(['message' => 'This token is missing the accounts:write scope.', 'code' => 'scope_missing', 'required_scope' => 'accounts:write']) }}</code></pre>
                        </div>
                    </div>
                    <div class="overflow-x-auto rounded-box border border-base-300">
                        <table class="table table-sm">
                            <thead>
                                <tr><th>Status</th><th>Code</th><th>What happened</th><th>What to do</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($errorCodes as [$status, $code, $meaning, $fix])
                                    <tr>
                                        <td>{{ $status }}</td>
                                        <td><code class="font-mono text-xs">{{ $code }}</code></td>
                                        <td class="text-sm text-base-content/80">{{ $meaning }}</td>
                                        <td class="text-sm text-base-content/80">{{ $fix }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <section id="pagination" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Pagination</h2>
                    <p class="text-sm text-base-content/80">
                        List endpoints return pages. Use <code>?page=2</code> to move and <code>?per_page=</code> to size a page
                        (default {{ $defaultPerPage }}, maximum {{ $maxPerPage }}). The response includes <code>meta.current_page</code>,
                        <code>meta.last_page</code>, <code>meta.total</code> and <code>links.next</code>, which is <code>null</code> on the last page.
                    </p>
                </section>

                <section id="idempotency" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Safe retries</h2>
                    <p class="text-sm text-base-content/80">
                        If a request that changes something times out, you cannot tell whether it ran. Send an <code>Idempotency-Key</code> header with a unique value
                        (a UUID works) and retry with the same value: the second call returns the first result instead of running twice. Keys are remembered for
                        {{ config('api.idempotency.ttl_hours') }} hours. Endpoints that move money mark the header as required.
                    </p>
                </section>

                <section id="dangerous" class="scroll-mt-24 space-y-3">
                    <h2 class="text-2xl font-semibold">Dangerous endpoints</h2>
                    <div class="rounded-box border border-error/40 bg-error/5 p-4 text-sm text-base-content/80">
                        <p>
                            Endpoints marked <span class="badge badge-error badge-xs">dangerous</span> move money out of the bank, change balances, or let staff choose how much a member is paid.
                            They work with a token only when all three are true:
                        </p>
                        <ol class="mt-2 list-decimal space-y-1 pl-5">
                            <li>An administrator has enabled dangerous API endpoints in admin settings. On this site they are currently <strong>{{ $dangerousEndpointsEnabled ? 'on' : 'off' }}</strong>.</li>
                            <li>The token carries the <code>{{ $dangerousScope }}</code> scope.</li>
                            <li>The token's owner holds the role permission the endpoint shows, exactly as on the admin page.</li>
                        </ol>
                        <p class="mt-2">Every one of them also requires an <code>Idempotency-Key</code> header.</p>
                    </div>
                    <p class="text-sm text-base-content/80">
                        Some things are never available with a token: managing users and roles, tokens, two-factor and passwords, system settings, software updates, backups and federation keys.
                    </p>
                </section>

                <section id="reference" class="scroll-mt-24 space-y-6">
                    <div class="space-y-3">
                        <h2 class="text-2xl font-semibold">Endpoint reference</h2>
                        <div class="flex flex-wrap items-end gap-3 rounded-box border border-base-300 bg-base-100 p-4">
                            <label class="block min-w-0 flex-1 space-y-1">
                                <span class="text-sm font-medium">Search endpoints</span>
                                <input type="search" class="input w-full" placeholder="Try: loan, withdraw, raid, /accounts"
                                       data-api-search aria-controls="reference">
                            </label>
                            <label class="block space-y-1">
                                <span class="text-sm font-medium">Method</span>
                                <select class="select" data-api-method-filter>
                                    <option value="">All</option>
                                    <option value="GET">GET (read)</option>
                                    <option value="WRITE">Changes</option>
                                </select>
                            </label>
                            <p class="pb-2 text-sm text-base-content/70" role="status" aria-live="polite">
                                <span data-api-result-count>{{ $endpointCount }}</span> endpoints shown
                            </p>
                        </div>
                    </div>

                    <p class="hidden rounded-box border border-base-300 bg-base-100 p-6 text-center text-sm text-base-content/70" data-api-empty>
                        No endpoint matches that search.
                    </p>

                    @foreach ($sections as $section)
                        <section id="section-{{ $section['key'] }}" class="scroll-mt-24 space-y-3" data-api-section>
                            <div>
                                <h3 class="flex flex-wrap items-center gap-2 text-xl font-semibold">
                                    {{ $section['title'] }}
                                    @if ($section['audience'] === 'staff') <span class="badge badge-outline badge-sm">staff</span> @endif
                                </h3>
                                @if ($section['summary'] !== '')
                                    <p class="mt-1 text-sm text-base-content/70">{{ $prose($section['summary']) }}</p>
                                @endif
                            </div>

                            <div class="divide-y divide-base-300 overflow-hidden rounded-box border border-base-300 bg-base-100">
                                @foreach ($section['endpoints'] as $endpoint)
                                    @include('user.partials.api-doc-endpoint')
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </section>
            </div>
        </div>
    </div>
@endsection
