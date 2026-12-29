<?php

namespace App\Providers;

use App\Observers\AuditObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Feature 23: log every change to these records.
        foreach (array_keys(AuditObserver::MODULES) as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}