<?php

namespace App\Providers;

use App\Services\ThirdParty\ProviderClient;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProviderClient::class, fn () => new ProviderClient(
            baseUrl:       config('services.payment_provider.base_url'),
            apiKey:        config('services.payment_provider.api_key'),
            webhookSecret: config('services.payment_provider.webhook_secret'),
        ));
    }

    public function boot(): void
    {
        // Force HTTPS for all generated URLs in non-local environments.
        // Real HTTP→HTTPS redirect should be handled at the reverse-proxy/nginx level.
        if (! $this->app->environment('local')) {
            URL::forceScheme('https');
        }
    }
}
