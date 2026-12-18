<?php

namespace App\Http\Controllers;

use App\Services\Settings\ApiAccessSettings;
use App\Support\Api\ApiScopes;
use App\Support\Api\Docs\ApiDocRegistry;
use App\Support\Api\Docs\OpenApiGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApiDocsController extends Controller
{
    public function __invoke(Request $request, ApiDocRegistry $registry, ApiAccessSettings $settings): View
    {
        $isStaff = (bool) $request->user()?->is_admin;
        $baseUrl = url('/api/v1');

        $sections = collect($registry->sections())
            ->filter(fn (array $section): bool => $isStaff || $section['audience'] !== 'staff')
            ->map(function (array $section) use ($baseUrl): array {
                $section['endpoints'] = array_map(
                    fn (array $endpoint): array => [...$endpoint, ...$this->example($endpoint, $baseUrl)],
                    $section['endpoints'],
                );

                return $section;
            })
            ->values();

        return view('user.api-docs', [
            'baseUrl' => $baseUrl,
            'sections' => $sections,
            'endpointCount' => $sections->sum(fn (array $section): int => count($section['endpoints'])),
            'isStaff' => $isStaff,
            'scopes' => array_filter(
                ApiScopes::all(),
                fn (array $scope): bool => $isStaff || $scope['audience'] !== 'staff',
            ),
            'rateLimits' => (array) config('api.rate_limits'),
            'maxPerPage' => (int) config('api.pagination.max_per_page', 100),
            'defaultPerPage' => (int) config('api.pagination.default_per_page', 25),
            'tokenAccessMode' => $settings->tokenAccessMode(),
            'dangerousEndpointsEnabled' => $settings->dangerousEndpointsEnabled(),
            'dangerousScope' => ApiScopes::dangerousScope(),
        ]);
    }

    /**
     * The same OpenAPI document the API serves, for the signed-in browser session.
     */
    public function openApi(OpenApiGenerator $generator): JsonResponse
    {
        return response()
            ->json($generator->generate(), 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
            ->header('Content-Disposition', 'attachment; filename="openapi.json"');
    }

    /**
     * A ready-to-run example request for an endpoint.
     *
     * @param  array<string, mixed>  $endpoint
     * @return array{example_url: string, example_body: array<string, mixed>|null, curl: string}
     */
    private function example(array $endpoint, string $baseUrl): array
    {
        $path = preg_replace_callback('/\{(\w+)\??\}/', static function (array $match) use ($endpoint): string {
            $example = $endpoint['path_params'][$match[1]]['example'] ?? null;

            return $example === null ? '{'.$match[1].'}' : rawurlencode((string) $example);
        }, $endpoint['path']);

        $query = [];

        foreach ($endpoint['query'] as $name => $parameter) {
            if ($parameter['required'] && array_key_exists('example', $parameter)) {
                $query[$name] = $parameter['example'];
            }
        }

        $url = $baseUrl.$path.($query === [] ? '' : '?'.http_build_query($query));
        $body = null;

        if ($endpoint['body'] !== []) {
            $body = [];

            foreach ($endpoint['body'] as $name => $parameter) {
                if (array_key_exists('example', $parameter)) {
                    data_set($body, $name, $parameter['example']);
                }
            }
        }

        $lines = ['curl'.($endpoint['method'] === 'GET' ? '' : ' -X '.$endpoint['method']).' "'.$url.'"'];
        $lines[] = '  -H "Authorization: Bearer YOUR_TOKEN"';
        $lines[] = '  -H "Accept: application/json"';

        if ($endpoint['idempotency'] === 'required') {
            $lines[] = '  -H "Idempotency-Key: a-unique-value-per-attempt"';
        }

        if ($body !== null) {
            $lines[] = '  -H "Content-Type: application/json"';
            $lines[] = "  -d '".json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."'";
        }

        return [
            'example_url' => $url,
            'example_body' => $body,
            'curl' => implode(" \\\n", $lines),
        ];
    }
}
