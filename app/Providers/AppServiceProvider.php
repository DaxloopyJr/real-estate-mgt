<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\TenantAssistant::class);
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        Blade::directive('money', fn (string $expression) => "<?php echo e(\App\Support\Currency::format({$expression})); ?>");
    }
}
