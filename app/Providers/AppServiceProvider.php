<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One instance per request, so product cards share one restock query
        $this->app->scoped(\App\Services\Ai\ProductRestockService::class);
        $this->app->scoped(\App\Services\PriceMatchService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
    }
}
