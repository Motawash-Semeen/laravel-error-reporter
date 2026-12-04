<?php

namespace Msemeen\ErrorReporter;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\ServiceProvider;
use Msemeen\ErrorReporter\Console\TestCommand;
use Throwable;

class ErrorReporterServiceProvider extends ServiceProvider
{
    /**
     * Exception handlers we already hooked into.
     *
     * @var \SplObjectStorage|null
     */
    protected $hookedHandlers;

    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/error-reporter.php', 'error-reporter');

        $this->app->singleton(ErrorReporter::class, function ($app) {
            return new ErrorReporter($app);
        });

        $this->app->alias(ErrorReporter::class, 'error-reporter');
    }

    public function boot()
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'error-reporter');

        if ($this->app->runningInConsole()) {
            $this->registerPublishing();

            $this->commands([
                TestCommand::class,
            ]);
        }

        $this->registerExceptionHook();
    }

    protected function registerPublishing(): void
    {
        $config = [__DIR__.'/../config/error-reporter.php' => $this->configPath('error-reporter.php')];
        $views = [__DIR__.'/../resources/views' => $this->resourcePath('views/vendor/error-reporter')];

        $this->publishes($config, 'error-reporter-config');
        $this->publishes($views, 'error-reporter-views');
        $this->publishes(array_merge($config, $views), 'error-reporter');
    }

    /**
     * Send every exception Laravel reports to the error reporter.
     *
     * Uses the handler's reportable() hook (Laravel 8+). It works with the
     * classic App\Exceptions\Handler and with bootstrap/app.php (Laravel 11+).
     */
    protected function registerExceptionHook(): void
    {
        $enabled = $this->app['config']->get('error-reporter.auto_report', true);

        if (! filter_var($enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)) {
            return;
        }

        $app = $this->app;
        $hooked = $this->hookedHandlers = $this->hookedHandlers ?: new \SplObjectStorage();

        $hook = function ($handler) use ($app, $hooked) {
            if (! is_object($handler) || ! method_exists($handler, 'reportable') || $hooked->contains($handler)) {
                return;
            }

            $hooked->attach($handler);

            // No return value: returning false would stop Laravel's own logging.
            $handler->reportable(function (Throwable $e) use ($app) {
                $app->make(ErrorReporter::class)->report($e);
            });
        };

        if ($this->app->resolved(ExceptionHandler::class)) {
            $hook($this->app->make(ExceptionHandler::class));
        } else {
            $this->app->afterResolving(ExceptionHandler::class, $hook);
        }
    }

    protected function configPath(string $path): string
    {
        if (function_exists('config_path')) {
            return config_path($path);
        }

        return $this->app->basePath('config'.DIRECTORY_SEPARATOR.$path);
    }

    protected function resourcePath(string $path): string
    {
        if (function_exists('resource_path')) {
            return resource_path($path);
        }

        return $this->app->basePath('resources'.DIRECTORY_SEPARATOR.$path);
    }
}
