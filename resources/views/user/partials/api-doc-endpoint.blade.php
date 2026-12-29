<details
    id="{{ $endpoint['id'] }}"
    class="group scroll-mt-24"
    data-api-endpoint
    data-method="{{ $endpoint['method'] }}"
    data-url="{{ $endpoint['example_url'] }}"
    data-url-template="{{ $baseUrl.$endpoint['path'] }}"
    data-body="{{ $endpoint['example_body'] === null ? '' : json_encode($endpoint['example_body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
    data-idempotency="{{ $endpoint['idempotency'] ?? '' }}"
    data-search="{{ strtolower(implode(' ', [$endpoint['method'], $endpoint['path'], $endpoint['summary'], $endpoint['scope'], $section['title'], implode(' ', $endpoint['permissions'])])) }}"
>
    <summary class="flex cursor-pointer list-none flex-wrap items-center gap-3 px-4 py-3 hover:bg-base-200/60 [&::-webkit-details-marker]:hidden">
        <span class="badge {{ $methodClasses[$endpoint['method']] ?? 'badge-ghost' }} badge-sm w-16 font-mono">{{ $endpoint['method'] }}</span>
        <code class="min-w-0 break-all font-mono text-sm">{{ $endpoint['path'] }}</code>
        <span class="min-w-0 flex-1 text-sm text-base-content/70">{{ $endpoint['summary'] }}</span>
        @if ($endpoint['dangerous']) <span class="badge badge-error badge-xs">dangerous</span> @endif
        @if ($endpoint['scope'])
            <span class="badge badge-ghost badge-sm font-mono">{{ $endpoint['scope'] }}</span>
        @else
            <span class="badge badge-ghost badge-sm">any token</span>
        @endif
    </summary>

    <div class="space-y-5 border-t border-base-300 px-4 py-4">
        @if ($endpoint['description'] !== '')
            <p class="text-sm text-base-content/80">{{ $prose($endpoint['description']) }}</p>
        @endif

        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Scope</dt>
                <dd>
                    @if ($endpoint['scope'])
                        <code class="font-mono text-xs">{{ $endpoint['scope'] }}</code>
                        @if ($endpoint['dangerous']) and <code class="font-mono text-xs">{{ $dangerousScope }}</code> @endif
                    @else
                        None. Any valid token works.
                    @endif
                </dd>
            </div>
            @if ($endpoint['staff'])
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Role permission</dt>
                    <dd>
                        Administrator account
                        @foreach ($endpoint['permission_requirements'] as $permissionGroup)
                            {{ $loop->first ? 'with' : 'and' }}
                            @foreach ($permissionGroup as $permission)
                                <code class="font-mono text-xs">{{ $permission }}</code>@if (! $loop->last) or @endif
                            @endforeach
                        @endforeach
                    </dd>
                </div>
            @endif
            @if ($endpoint['rate_limits'] !== [])
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Extra rate limit</dt>
                    <dd>{{ implode('; ', $endpoint['rate_limits']) }}</dd>
                </div>
            @endif
            @if ($endpoint['idempotency'] !== null)
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Idempotency-Key</dt>
                    <dd>{{ $endpoint['idempotency'] === 'required' ? 'Required' : 'Supported' }}</dd>
                </div>
            @endif
            @if ($endpoint['requires_game_api'])
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide nexus-text-muted">Availability</dt>
                    <dd>Refused while the Politics &amp; War API is down.</dd>
                </div>
            @endif
        </dl>

        @foreach (['path_params' => 'Path parameters', 'query' => 'Query parameters', 'body' => 'JSON body'] as $parameterKey => $parameterTitle)
            @continue($endpoint[$parameterKey] === [])
            <div>
                <p class="mb-1 text-sm font-medium">{{ $parameterTitle }}</p>
                <div class="overflow-x-auto rounded border border-base-300">
                    <table class="table table-xs">
                        <thead><tr><th>Name</th><th>Type</th><th>Required</th><th>Description</th></tr></thead>
                        <tbody>
                            @foreach ($endpoint[$parameterKey] as $parameterName => $parameter)
                                <tr>
                                    <td><code class="font-mono">{{ $parameterName }}</code></td>
                                    <td>{{ $parameter['type'] }}</td>
                                    <td>{{ $parameter['required'] ? 'yes' : 'no' }}</td>
                                    <td class="text-base-content/80">
                                        {{ $prose($parameter['description']) }}
                                        @isset($parameter['enum']) One of: @foreach ($parameter['enum'] as $enumValue)<code>{{ $enumValue }}</code>@if (! $loop->last), @endif @endforeach. @endisset
                                        @isset($parameter['default']) Default: <code>{{ is_bool($parameter['default']) ? ($parameter['default'] ? 'true' : 'false') : $parameter['default'] }}</code>. @endisset
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <div data-api-sample-group>
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <div class="join" role="group" aria-label="Example language">
                    <button type="button" class="btn btn-xs join-item btn-active" data-api-language="curl">curl</button>
                    <button type="button" class="btn btn-xs join-item" data-api-language="javascript">JavaScript</button>
                    <button type="button" class="btn btn-xs join-item" data-api-language="python">Python</button>
                </div>
                <button type="button" class="btn btn-ghost btn-xs" data-api-copy-sample>Copy</button>
            </div>
            <pre class="overflow-x-auto rounded bg-base-200 p-3 text-xs"><code data-api-sample>{{ $endpoint['curl'] }}</code></pre>
        </div>

        @if ($endpoint['response'] !== null)
            <div>
                <p class="mb-1 text-sm font-medium">Example response <span class="font-normal text-base-content/60">({{ $endpoint['response_status'] }})</span></p>
                <pre class="max-h-96 overflow-auto rounded bg-base-200 p-3 text-xs"><code>{{ $json($endpoint['response']) }}</code></pre>
            </div>
        @endif

        @if ($endpoint['errors'] !== [])
            <div>
                <p class="mb-1 text-sm font-medium">When it is refused</p>
                <ul class="space-y-1 text-sm text-base-content/80">
                    @foreach ($endpoint['errors'] as $status => $errorText)
                        <li><span class="badge badge-ghost badge-sm mr-1">{{ $status }}</span> {{ $prose($errorText) }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($endpoint['notes'] !== [])
            <ul class="list-disc space-y-1 pl-5 text-sm text-base-content/80">
                @foreach ($endpoint['notes'] as $note)
                    <li>{{ $prose($note) }}</li>
                @endforeach
            </ul>
        @endif

        @if ($endpoint['method'] === 'GET')
            <div class="rounded border border-base-300 p-3" data-api-try>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="block min-w-0 flex-1 space-y-1">
                        <span class="text-sm font-medium">Try it with your own data</span>
                        <input type="text" class="input input-sm w-full font-mono" value="{{ $endpoint['example_url'] }}"
                               data-api-try-url aria-label="Request URL for {{ $endpoint['summary'] }}">
                    </label>
                    <button type="button" class="btn btn-primary btn-sm" data-api-try-run>Send request</button>
                </div>
                <p class="mt-1 text-xs text-base-content/60">
                    Runs as you, signed in to this browser, and only reads. Replace anything in {braces} first.
                </p>
                <pre class="mt-2 hidden max-h-96 overflow-auto rounded bg-base-200 p-3 text-xs" data-api-try-output tabindex="0"></pre>
            </div>
        @endif
    </div>
</details>
