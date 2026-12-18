<?php

namespace SmartGuyCodes\Billing;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use SmartGuyCodes\Billing\Console\Commands\InstallCommand;
use SmartGuyCodes\Billing\Console\Commands\ProcessDunningCommand;
use SmartGuyCodes\Billing\Console\Commands\ProcessRenewalsCommand;
use SmartGuyCodes\Billing\Console\Commands\SendRemindersCommand;
use SmartGuyCodes\Billing\Http\Middleware\EnsureBillingAdmin;
use SmartGuyCodes\Billing\Services\BillingManager;
use SmartGuyCodes\Billing\Services\DunningService;
use SmartGuyCodes\Billing\Services\PaymentService;
use SmartGuyCodes\Billing\Services\SubscriptionService;

class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/billing.php', 'billing');

        $this->app->singleton(BillingManager::class, fn ($app) => new BillingManager($app));
        $this->app->alias(BillingManager::class, 'billing');

        $this->app->singleton(PaymentService::class);
        $this->app->singleton(SubscriptionService::class);
        $this->app->singleton(DunningService::class);

        $this->registerLogChannel();
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'billing');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        $this->app->make(Router::class)->aliasMiddleware('billing.admin', EnsureBillingAdmin::class);

        $this->loadRoutesFrom(__DIR__ . '/../routes/api.php');

        if (filter_var(config('billing.admin.enabled', true), FILTER_VALIDATE_BOOLEAN)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->registerPublishing();

            $this->commands([
                InstallCommand::class,
                ProcessRenewalsCommand::class,
                ProcessDunningCommand::class,
                SendRemindersCommand::class,
            ]);
        }
    }

    /**
     * Provide a default `billing` log channel unless the host app defines one.
     */
    protected function registerLogChannel(): void
    {
        if (config('logging.channels.billing')) {
            return;
        }

        config(['logging.channels.billing' => [
            'driver' => 'daily',
            'path'   => storage_path('logs/billing.log'),
            'level'  => config('billing.log_level', 'debug'),
            'days'   => 14,
        ]]);
    }

    protected function registerPublishing(): void
    {
        $this->publishes([
            __DIR__ . '/../config/billing.php' => config_path('billing.php'),
        ], 'billing-config');

        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'billing-migrations');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/billing'),
        ], 'billing-views');
    }
}
