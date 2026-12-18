<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// The docs ship with the package. These tests fail when the code gains a
// route, setting, event or command that the docs don't mention, when the
// docs mention a setting the code doesn't read, or when a docs link breaks.

function docsPath(string $file = ''): string
{
    return dirname(__DIR__, 2) . '/docs' . ($file === '' ? '' : '/' . $file);
}

function docsText(string $file): string
{
    return file_get_contents(docsPath($file));
}

/** "/invoices/{invoice}" and "/invoices/{id}" both become "/invoices/{}". */
function withoutParamNames(string $text): string
{
    return preg_replace('/\{[^}]*\}/', '{}', $text);
}

/** The env variables config/billing.php reads. */
function configEnvVars(): array
{
    preg_match_all("/getenv\\('([A-Z0-9_]+)'\\)/", file_get_contents(dirname(__DIR__, 2) . '/config/billing.php'), $m);

    return array_values(array_unique($m[1]));
}

/** GitHub's anchor for a Markdown heading. */
function headingAnchor(string $heading): string
{
    $slug = mb_strtolower(trim($heading));
    $slug = preg_replace('/[^\p{L}\p{N}\s_-]/u', '', $slug);

    return preg_replace('/\s/', '-', $slug);
}

/** The anchors of every heading in a Markdown file, skipping code blocks. */
function headingAnchors(string $markdown): array
{
    $anchors = [];
    $inCode  = false;

    foreach (preg_split('/\R/', $markdown) as $line) {
        if (str_starts_with(ltrim($line), '```')) {
            $inCode = ! $inCode;
            continue;
        }

        if (! $inCode && preg_match('/^#{1,6}\s+(.+?)\s*#*$/', $line, $m)) {
            $anchors[] = headingAnchor($m[1]);
        }
    }

    return $anchors;
}

// -------------------------------------------------------------------------
// Code → docs
// -------------------------------------------------------------------------

it('documents every API and webhook route in docs/api.md', function () {
    $api = withoutParamNames(docsText('api.md'));

    $missing = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => Str::startsWith($route->getName() ?? '', ['billing.api.', 'billing.webhooks.']))
        ->flatMap(fn ($route) => collect($route->methods())
            ->reject(fn ($method) => $method === 'HEAD')
            ->map(fn ($method) => $method . ' /' . withoutParamNames($route->uri())))
        ->reject(fn ($entry) => str_contains($api, $entry))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('documents every env variable the config reads in docs/configuration.md', function () {
    $docs = docsText('configuration.md');

    $missing = array_values(array_filter(configEnvVars(), fn ($var) => ! str_contains($docs, $var)));

    expect($missing)->toBe([]);
});

it('documents every config key in docs/configuration.md', function () {
    $docs = docsText('configuration.md');
    $keys = [];

    foreach (config('billing') as $key => $value) {
        $keys[] = $key;

        if (is_array($value) && ! array_is_list($value)) {
            foreach (array_keys($value) as $child) {
                $keys[] = "{$key}.{$child}";
            }
        }
    }

    $missing = array_values(array_filter($keys, fn ($key) => ! str_contains($docs, "`{$key}`")));

    expect($missing)->toBe([]);
});

it('documents every event in docs/usage.md', function () {
    $usage = docsText('usage.md');

    $missing = collect(glob(dirname(__DIR__, 2) . '/src/Events/*.php'))
        ->map(fn ($file) => basename($file, '.php'))
        ->reject(fn ($event) => str_contains($usage, "`{$event}`"))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('documents every billing command', function () {
    $docs = collect(glob(docsPath('*.md')))->map(fn ($file) => file_get_contents($file))->implode("\n");

    $missing = collect(array_keys(Artisan::all()))
        ->filter(fn ($name) => str_starts_with($name, 'billing:'))
        ->reject(fn ($name) => preg_match('/(?<![\w:-])' . preg_quote($name, '/') . '(?![\w:-])/', $docs))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

// -------------------------------------------------------------------------
// Docs → code
// -------------------------------------------------------------------------

it('only lists env variables in docs/configuration.md that the config reads', function () {
    preg_match_all('/^\s*([A-Z][A-Z0-9_]+)=/m', docsText('configuration.md'), $m);

    $unknown = array_values(array_diff(array_unique($m[1]), configEnvVars()));

    expect($unknown)->toBe([]);
});

// -------------------------------------------------------------------------
// Docs structure
// -------------------------------------------------------------------------

it('links every docs page from docs/index.md', function () {
    $index = docsText('index.md');

    $missing = collect(glob(docsPath('*.md')))
        ->map(fn ($file) => basename($file))
        ->reject(fn ($page) => $page === 'index.md' || str_contains($index, "({$page})"))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});

it('has no broken relative links or anchors', function () {
    $root  = dirname(__DIR__, 2);
    $files = array_merge(glob(docsPath('*.md')), ["{$root}/README.md", "{$root}/CONTRIBUTING.md", "{$root}/SECURITY.md", "{$root}/CODE_OF_CONDUCT.md", "{$root}/ROADMAP.md"]);
    $broken = [];

    foreach ($files as $file) {
        // Ignore links inside fenced code blocks.
        $markdown = preg_replace('/^```.*?^```/ms', '', file_get_contents($file));

        preg_match_all('/\]\(([^)\s]+)\)/', $markdown, $m);

        foreach ($m[1] as $link) {
            if (preg_match('#^(https?:|mailto:)#', $link)) {
                continue;
            }

            [$path, $anchor] = array_pad(explode('#', $link, 2), 2, null);
            $target = $path === '' ? $file : dirname($file) . '/' . $path;
            $label  = Str::after($file, $root . '/') . " → {$link}";

            if (! file_exists($target)) {
                $broken[] = $label;
                continue;
            }

            if ($anchor !== null && str_ends_with($target, '.md')
                && ! in_array($anchor, headingAnchors(file_get_contents($target)), true)) {
                $broken[] = $label;
            }
        }
    }

    expect($broken)->toBe([]);
});
