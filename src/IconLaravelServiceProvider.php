<?php

namespace Teksite\IconLaravel;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Teksite\IconLaravel\Component\Icon;
use Teksite\IconLaravel\Component\TekIcon;
use Teksite\IconLaravel\Service\IconManager;


class IconLaravelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerConfig();
        $this->registerStubPath();
        $this->registerSingletons();
    }

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->bootViews();
        if ($this->app->runningInConsole()) $this->publish();
    }


    private function registerConfig(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/icon-setting.php', 'icon-setting');
    }

    private function registerStubPath(): void
    {
        $this->app->bind('icon.default.path', function () {
            return __DIR__.DIRECTORY_SEPARATOR."resources".DIRECTORY_SEPARATOR;
        });
    }

    private function registerSingletons(): void
    {
        $this->app->singleton(IconManager::class);
    }

    private function bootViews(): void
    {
        $this->loadViewsFrom(__DIR__.'/resources/views', 'icon');

        Blade::component('icon', Icon::class);
        Blade::component('tkicon', TekIcon::class);
    }

    private function publish(): void
    {
        // Configuration
        $this->publishes([
            __DIR__.'/config/icon-setting.php' => config_path('icon-setting.php'),
        ], ['icon', 'icon-setting']);

        // Icon Picker JavaScript
        $this->publishes([
            __DIR__.'/resources/icon-picker.min.js' => public_path('vendor/icons/icon-picker.js'),
        ], ['icon', 'icon-js']);

        // Icon JSON collections
        $this->publishes([
            __DIR__.'/resources/outline.json' => public_path('vendor/icons/outline.json'),
            __DIR__.'/resources/solid.json'   => public_path('vendor/icons/solid.json'),
        ], ['icon', 'icons-list']);

        // All frontend assets (JavaScript + JSON)
        $this->publishes([
            __DIR__.'/resources/icon-picker.min.js' => public_path('vendor/icons/icon-picker.js'),
            __DIR__.'/resources/outline.json'       => public_path('vendor/icons/outline.json'),
            __DIR__.'/resources/solid.json'         => public_path('vendor/icons/solid.json'),
        ], ['icon', 'icon-assets']);

        // Views
        $this->publishes([
            __DIR__.'/resources/views' => resource_path('views/vendor/icon'),
        ], ['icon', 'icon-views']);

    }
}
