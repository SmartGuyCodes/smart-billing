<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// Safaricom rejects callback URLs that contain certain words, in any case.

it('serves the mobile money webhooks under /api/webhooks/mobile', function (string $path) {
    $this->postJson($path, [])->assertOk();
})->with([
    '/api/webhooks/mobile/stk-callback',
    '/api/webhooks/mobile/c2b/validate',
    '/api/webhooks/mobile/c2b/confirm',
    '/api/webhooks/mobile/b2c/result',
    '/api/webhooks/mobile/b2c/timeout',
]);

it('no longer serves the old webhook paths', function () {
    $this->postJson('/api/billing/webhooks/mpesa/callback', [])->assertNotFound();
});

it('keeps words Safaricom rejects out of every webhook URL', function () {
    $blocked = ['mpesa', 'm-pesa', 'safaricom', 'exe', 'exec', 'cmd', 'sql', 'query'];

    $offending = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => Str::startsWith($route->getName() ?? '', 'billing.webhooks.'))
        ->map(fn ($route) => $route->uri())
        ->filter(fn ($uri) => Str::contains(Str::lower($uri), $blocked))
        ->values()
        ->all();

    expect($offending)->toBe([]);
});
