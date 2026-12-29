<?php

namespace Tests\Concerns;

use App\Support\Api\Docs\ApiDocRegistry;

trait AssertsApiContract
{
    /**
     * Assert every token-accessible route whose name starts with one of the prefixes
     * has an entry in resources/api-docs.
     */
    protected function assertApiRoutesDocumented(string ...$namePrefixes): void
    {
        $registry = app(ApiDocRegistry::class);
        $documented = $registry->documentedRouteNames();
        $routes = array_filter(
            array_keys($registry->publicRoutes()),
            static fn (string $name): bool => collect($namePrefixes)->contains(
                static fn (string $prefix): bool => str_starts_with($name, $prefix),
            ),
        );

        $this->assertNotEmpty($routes, 'No public API routes match: '.implode(', ', $namePrefixes));
        $this->assertSame([], array_values(array_diff($routes, $documented)), 'These API routes have no docs entry.');
    }
}
