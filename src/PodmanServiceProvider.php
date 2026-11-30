<?php

declare(strict_types=1);

namespace Foxws\Podman;

use Foxws\Podman\Support\Vite\ViteStartingPage;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Throwable;

class PodmanServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laravel-podman')
            ->hasConfigFile('podman')
            ->hasCommands(
                Commands\IdleCommand::class,
            );
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Support\Idle\PodmanIdle::class);
    }

    public function packageBooted(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                $handler->renderable(fn (Throwable $exception, Request $request) => $this->app->make(ViteStartingPage::class)->render($exception, $request));
            }
        });
    }
}
