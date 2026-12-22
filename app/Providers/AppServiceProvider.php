<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($publicPath = config('app.public_path')) {
            $this->app->usePublicPath($publicPath);
            config(['filesystems.disks.public.root' => $publicPath.'/storage']);
        }
        require_once app_path('Support/helpers.php');
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();
        if (\App\Support\CanonicalUrl::isPublicHost((string) parse_url(config('app.url'), PHP_URL_HOST))) {
            \Illuminate\Support\Facades\URL::forceRootUrl(\App\Support\CanonicalUrl::ORIGIN);
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }
        if (!$this->app->runningUnitTests()) {
            $this->app->make(\App\Services\EmailSettings::class)->apply();
            $this->app->make(\App\Services\CcavenueSettings::class)->apply();
            $this->app->make(\App\Services\FormProtectionSettings::class)->apply();
        }
    }
}
