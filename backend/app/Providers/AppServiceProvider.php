<?php

namespace App\Providers;

use App\Ai\LlamaCppProvider;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\AiManager;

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
        app(AiManager::class)->extend('llamacpp', function ($app, array $config): LlamaCppProvider {
            $events = $app->make(Dispatcher::class);

            return new LlamaCppProvider($config, $events);
        });
    }
}
