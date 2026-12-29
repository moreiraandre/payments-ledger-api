<?php

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

/** @return array<string, mixed> */
function openApiSpec(): array
{
    /** @var array<string, mixed> */
    return Yaml::parseFile(base_path('docs/openapi.yaml'));
}

it('documents every API route with matching methods', function () {
    $documented = [];
    foreach (openApiSpec()['paths'] as $path => $methods) {
        foreach (array_keys($methods) as $method) {
            $documented[] = strtoupper($method).' '.$path;
        }
    }

    $actual = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'charges') || str_starts_with($route->uri(), 'webhook-') || str_starts_with($route->uri(), 'pix') || $route->uri() === 'health')
        ->flatMap(fn ($route) => collect($route->methods())
            ->reject(fn ($m) => $m === 'HEAD')
            ->map(fn ($m) => $m.' /'.preg_replace('/\{(\w+)\??\}/', '{$1}', $route->uri())))
        ->values()
        ->all();

    expect($documented)->toEqualCanonicalizing($actual);
});

it('references only schemas that exist', function () {
    $spec = openApiSpec();
    $defined = array_keys($spec['components']['schemas']);

    preg_match_all('~#/components/schemas/(\w+)~', (string) file_get_contents(base_path('docs/openapi.yaml')), $matches);

    expect(array_diff(array_unique($matches[1]), $defined))->toBe([]);
});
