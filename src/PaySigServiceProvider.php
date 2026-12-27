<?php

declare(strict_types=1);

namespace PaySig\Laravel;

use Illuminate\Support\ServiceProvider;
use PaySig\Laravel\Console\CreateCheckoutCommand;
use PaySig\Laravel\Console\DoctorCommand;
use PaySig\Laravel\Console\CheckoutStatusCommand;
use PaySig\Laravel\Http\Middleware\VerifyPaySigWebhook;
use PaySig\Sdk\Client;

final class PaySigServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/paysig.php', 'paysig');
        $this->app->singleton(Configuration::class);
        $this->app->singleton(LaravelTransport::class);
        $this->app->singleton(WebhookVerifier::class);
        $this->app->singleton(Client::class, function ($app) {
            [$key, $secret] = $app->make(Configuration::class)->apiCredentials();
            return new Client($key, $secret, $app->make(LaravelTransport::class));
        });
        $this->app->singleton(PaySig::class, fn ($app) => new PaySig(fn () => $app->make(Client::class), $app->make(WebhookVerifier::class)));
        $this->app->alias(PaySig::class, 'paysig');
    }

    public function boot(): void
    {
        $this->app->make('router')->aliasMiddleware('paysig.webhook', VerifyPaySigWebhook::class);
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/paysig.php' => config_path('paysig.php')], 'paysig-config');
            $this->commands([DoctorCommand::class, CreateCheckoutCommand::class, CheckoutStatusCommand::class]);
        }
    }
}
