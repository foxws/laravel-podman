<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->publishPath = sys_get_temp_dir().'/podman-publish-'.uniqid();
    config(['podman.publish_path' => $this->publishPath]);
});

afterEach(function () {
    File::deleteDirectory($this->publishPath);
});

it('generates the default presets', function () {
    config(['podman.presets' => 'production,development']);

    $this->artisan('podman:setup')
        ->expectsOutputToContain("Preset production generated to {$this->publishPath}/production")
        ->expectsOutputToContain("Preset development generated to {$this->publishPath}/development")
        ->expectsOutputToContain('Setup complete. Generated: production, development')
        ->assertExitCode(0);

    expect(File::exists("{$this->publishPath}/production/app.quadlets"))->toBeTrue()
        ->and(File::exists("{$this->publishPath}/development/app.quadlets"))->toBeTrue();
});

it('accepts the preset option, overriding the default presets', function () {
    config(['podman.presets' => 'production,development']);

    $this->artisan('podman:setup', ['--preset' => ['development']])
        ->expectsOutputToContain('Setup complete. Generated: development')
        ->assertExitCode(0);

    expect(File::exists("{$this->publishPath}/production"))->toBeFalse()
        ->and(File::exists("{$this->publishPath}/development/app.quadlets"))->toBeTrue();
});

it('reports an error and stops when no default presets are configured and none are given', function () {
    config(['podman.presets' => '']);

    $this->artisan('podman:setup')
        ->expectsOutputToContain('No default presets are configured.')
        ->assertExitCode(1);
});

it('refuses to run when podman is disabled', function () {
    config(['podman.enabled' => false, 'podman.presets' => 'development']);

    $this->artisan('podman:setup')
        ->expectsOutputToContain('Podman is disabled.')
        ->assertExitCode(1);

    expect(File::isDirectory("{$this->publishPath}/development"))->toBeFalse();
});
