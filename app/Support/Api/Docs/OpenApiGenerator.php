<?php

namespace App\Support\Api\Docs;

use App\Support\Api\ApiScopes;

/**
 * Turns the API reference into an OpenAPI 3.1 document so tool authors can
 * generate clients or import the API into Postman, Insomnia and similar tools.
 */
class OpenApiGenerator
{
    public function __construct(private readonly ApiDocRegistry $registry) {}

    /**
     * @return array<string, mixed>
     */
    public function generate(): array
    {
        $paths = [];
        $tags = [];

        foreach ($this->registry->sections() as $section) {
            $tags[] = ['name' => $section['title'], 'description' => $section['summary']];

            foreach ($section['endpoints'] as $endpoint) {
                $paths[$endpoint['path']][strtolower($endpoint['method'])] = $this->operation($section['title'], $endpoint);
            }
        }

        ksort($paths);

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => config('app.name').' API',
                'version' => (string) config('api.version', 'v1'),
                'description' => 'Personal access token API. Send the token as `Authorization: Bearer <token>`.',
            ],
            'servers' => [['url' => url('/api/v1')]],
            'security' => [['bearerAuth' => []]],
            'tags' => $tags,
            'paths' => $paths,
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'A personal access token created in user settings.',
                    ],
                ],
                'schemas' => [
                    'Error' => [
                        'type' => 'object',
                        'required' => ['message', 'code'],
                        'properties' => [
                            'message' => ['type' => 'string'],
                            'code' => ['type' => 'string'],
                            'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                        ],
                    ],
                ],
            ],
            'x-scopes' => array_map(
                static fn (array $scope): array => array_intersect_key($scope, array_flip(['audience', 'label', 'description', 'dangerous'])),
                ApiScopes::all(),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $endpoint
     * @return array<string, mixed>
     */
    private function operation(string $tag, array $endpoint): array
    {
        $parameters = [];

        foreach ($endpoint['path_params'] as $name => $parameter) {
            $parameters[] = $this->parameter($name, 'path', [...$parameter, 'required' => true]);
        }

        foreach ($endpoint['query'] as $name => $parameter) {
            $parameters[] = $this->parameter($name, 'query', $parameter);
        }

        if ($endpoint['idempotency'] !== null) {
            $parameters[] = [
                'name' => 'Idempotency-Key',
                'in' => 'header',
                'required' => $endpoint['idempotency'] === 'required',
                'description' => 'A unique value per attempt. Repeating a request with the same key returns the first response.',
                'schema' => ['type' => 'string', 'maxLength' => 255],
            ];
        }

        $operation = [
            'operationId' => $endpoint['name'],
            'tags' => [$tag],
            'summary' => $endpoint['summary'],
            'description' => trim($endpoint['description']."\n\n".implode("\n", array_map(static fn (string $note): string => '- '.$note, $endpoint['notes']))),
            'parameters' => $parameters,
            'responses' => [
                (string) $endpoint['response_status'] => array_filter([
                    'description' => 'Success',
                    'content' => $endpoint['response'] === null ? null : [
                        'application/json' => ['example' => $endpoint['response']],
                    ],
                ]),
                '401' => ['description' => 'Missing, expired or revoked token.'],
                '403' => ['description' => 'The token lacks the scope, or the account lacks the permission.'],
                '429' => ['description' => 'Rate limited. Retry after the Retry-After header.'],
            ],
            'x-scope' => $endpoint['scope'],
            'x-permissions' => $endpoint['permissions'],
            'x-permission-requirements' => $endpoint['permission_requirements'],
            'x-staff' => $endpoint['staff'],
            'x-dangerous' => $endpoint['dangerous'],
            'x-rate-limits' => $endpoint['rate_limits'],
        ];

        foreach ($endpoint['errors'] as $status => $description) {
            $operation['responses'][(string) $status] = ['description' => $description];
        }

        if ($endpoint['body'] !== []) {
            $properties = [];
            $required = [];
            $example = [];

            foreach ($endpoint['body'] as $name => $parameter) {
                $properties[$name] = array_filter([
                    ...$this->schema($parameter),
                    'description' => $parameter['description'],
                ], static fn (mixed $value): bool => $value !== '' && $value !== null);

                if ($parameter['required']) {
                    $required[] = $name;
                }

                if (array_key_exists('example', $parameter)) {
                    $example[$name] = $parameter['example'];
                }
            }

            $operation['requestBody'] = [
                'required' => $required !== [],
                'content' => [
                    'application/json' => array_filter([
                        'schema' => array_filter(['type' => 'object', 'required' => $required, 'properties' => $properties]),
                        'example' => $example,
                    ]),
                ],
            ];
        }

        return $operation;
    }

    /**
     * @param  array<string, mixed>  $parameter
     * @return array<string, mixed>
     */
    private function parameter(string $name, string $in, array $parameter): array
    {
        return array_filter([
            'name' => $name,
            'in' => $in,
            'required' => (bool) $parameter['required'],
            'description' => $parameter['description'],
            'schema' => $this->schema($parameter),
            'example' => $parameter['example'] ?? null,
        ], static fn (mixed $value): bool => $value !== '' && $value !== null);
    }

    /**
     * @param  array<string, mixed>  $parameter
     * @return array<string, mixed>
     */
    private function schema(array $parameter): array
    {
        $type = match ($parameter['type']) {
            'integer', 'int' => 'integer',
            'number', 'float', 'decimal' => 'number',
            'boolean', 'bool' => 'boolean',
            'array' => 'array',
            'object' => 'object',
            default => 'string',
        };

        return array_filter([
            'type' => $type,
            'format' => in_array($parameter['type'], ['date', 'date-time'], true) ? $parameter['type'] : null,
            'enum' => $parameter['enum'] ?? null,
            'default' => $parameter['default'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
