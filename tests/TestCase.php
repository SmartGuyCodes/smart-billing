<?php

namespace SmartGuyCodes\Billing\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as Orchestra;
use SmartGuyCodes\Billing\BillingServiceProvider;
use SmartGuyCodes\Billing\Tests\Fixtures\FakeDriver;
use SmartGuyCodes\Billing\Tests\Fixtures\User;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [BillingServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];

        // Enough M-Pesa config for MpesaDriver to construct. Tests that send
        // STK pushes swap in FakeDriver: never call Safaricom from tests.
        foreach (['consumer_key', 'consumer_secret', 'shortcode', 'passkey', 'callback_url'] as $key) {
            $config->set("billing.drivers.mpesa.{$key}", 'test');
        }

        $config->set('billing.dunning.retry_intervals', [1, 3, 7]);
        $config->set('billing.dunning.max_retries', 3);
        $config->set('billing.dunning.grace_period_days', 3);

        // The API routes use auth:sanctum, and Sanctum isn't a dependency of
        // the package: stand in a session guard with that name.
        $config->set('auth.guards.sanctum', ['driver' => 'session', 'provider' => 'users']);
        $config->set('auth.providers.users.model', User::class);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');
    }

    /**
     * Replace the mpesa driver with a fake that records every payment it
     * is asked to start.
     */
    protected function fakeDriver(): FakeDriver
    {
        $fake    = new FakeDriver();
        $manager = $this->app->make('billing');

        $manager->forgetDrivers();
        $manager->extend('mpesa', fn () => $fake);

        return $fake;
    }
}
