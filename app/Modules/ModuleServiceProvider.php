<?php

namespace App\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Base provider for every module in app/Modules/<Module>/.
 *
 * It loads the module's routes.php inside the `web` middleware group. Modules override
 * boot() (calling parent::boot()) to register policies, rate limiters, etc.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->bootRoutes();
    }

    protected function bootRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $routes = $this->modulePath().'/routes.php';

        if (is_file($routes)) {
            Route::middleware('web')->group($routes);
        }
    }

    /**
     * The module's directory, i.e. the directory containing the concrete provider.
     */
    protected function modulePath(): string
    {
        return dirname((string) (new ReflectionClass($this))->getFileName());
    }
}
