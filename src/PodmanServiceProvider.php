<?php

declare(strict_types=1);

namespace Foxws\Podman;

use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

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
}
