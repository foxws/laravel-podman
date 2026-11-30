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

it('generates the selected preset to the publish path', function () {
    $this->artisan('podman:generate')
        ->expectsQuestion('Select a preset to generate', 'production')
        ->expectsOutputToContain("Preset production generated to {$this->publishPath}/production")
        ->assertExitCode(0);

    expect(File::exists("{$this->publishPath}/production/app.quadlets"))->toBeTrue()
        ->and(File::exists("{$this->publishPath}/production/runtimes/Containerfile"))->toBeTrue();
});

it('accepts the preset name as an argument, skipping the prompt', function () {
    $this->artisan('podman:generate', ['preset' => 'development'])
        ->expectsOutputToContain("Preset development generated to {$this->publishPath}/development")
        ->assertExitCode(0);

    expect(File::exists("{$this->publishPath}/development/app.quadlets"))->toBeTrue()
        ->and(File::exists("{$this->publishPath}/development/runtimes/Containerfile"))->toBeTrue();
});

it('substitutes placeholders in the generated quadlets file', function () {
    config(['podman.quadlet_prefix' => 'acme']);

    $this->artisan('podman:generate', ['preset' => 'production'])
        ->assertExitCode(0);

    expect(File::get("{$this->publishPath}/production/app.quadlets"))->toContain('localhost/acme:latest');
});

it('passes the uid and gid to the image build', function (string $preset) {
    config(['podman.quadlet_uid' => 1234, 'podman.quadlet_gid' => 5678]);

    $this->artisan('podman:generate', ['preset' => $preset])->assertExitCode(0);

    expect(File::get("{$this->publishPath}/{$preset}/app.quadlets"))
        ->toContain("BuildArg=UID=1234\nBuildArg=GID=5678");
})->with(['development', 'production']);

it('overrides the working path for this run via --working-path', function () {
    $this->artisan('podman:generate', [
        'preset' => 'production',
        '--working-path' => '/srv/my-app',
    ])->assertExitCode(0);

    expect(File::get("{$this->publishPath}/production/app.quadlets"))->toContain('/srv/my-app');
    expect(config('podman.working_path'))->toBe('/srv/my-app');
});

it('refuses to run when podman is disabled', function () {
    config(['podman.enabled' => false]);

    $this->artisan('podman:generate', ['preset' => 'development'])
        ->expectsOutputToContain('Podman is disabled.')
        ->assertExitCode(1);

    expect(File::isDirectory("{$this->publishPath}/development"))->toBeFalse();
});

it('starts a queue worker alongside the app instead of horizon in development', function () {
    $this->artisan('podman:generate', ['preset' => 'development'])->assertExitCode(0);

    $application = config('podman.quadlet_prefix');

    expect(File::get("{$this->publishPath}/development/queue.quadlets"))
        ->toContain("# FileName={$application}-queue")
        ->toContain('artisan queue:work --sleep=3 --tries=3 --max-time=3600')
        ->toContain("PartOf={$application}.container")
        ->and(File::get("{$this->publishPath}/development/app.quadlets"))
        ->toMatch("/^Wants=.*{$application}-queue\\.container/m")
        ->not->toContain("{$application}-horizon.container");
});

it('restarts horizon on file changes in development only', function () {
    $this->artisan('podman:generate', ['preset' => 'development'])->assertExitCode(0);
    $this->artisan('podman:generate', ['preset' => 'production'])->assertExitCode(0);

    expect(File::get("{$this->publishPath}/development/horizon.quadlets"))
        ->toContain('/app/artisan horizon:listen"')
        ->and(File::get("{$this->publishPath}/production/horizon.quadlets"))
        ->toContain('/app/artisan horizon"');
});

it('does not bind sidecars to the app', function (string $preset) {
    $this->artisan('podman:generate', ['preset' => $preset])->assertExitCode(0);

    foreach (File::glob("{$this->publishPath}/{$preset}/*.quadlets") as $quadlet) {
        expect(File::get($quadlet))->not->toContain('BindsTo=');
    }
})->with(['development', 'production']);

it('does not start reverb with the app by default', function (string $preset) {
    $this->artisan('podman:generate', ['preset' => $preset])->assertExitCode(0);

    $application = config('podman.quadlet_prefix');

    expect(File::exists("{$this->publishPath}/{$preset}/reverb.quadlets"))->toBeTrue()
        ->and(File::get("{$this->publishPath}/{$preset}/app.quadlets"))
        ->not->toContain("{$application}-reverb.container");
})->with(['development', 'production']);

it('runs the app all the time on its own network, published on the configured port', function (string $preset) {
    config([
        'podman.quadlet_prefix' => 'acme',
        'podman.port' => 19000,
    ]);

    $this->artisan('podman:generate', ['preset' => $preset])->assertExitCode(0);

    expect(File::get("{$this->publishPath}/{$preset}/app.quadlets"))
        ->not->toContain('StopWhenUnneeded=')
        ->toMatch('/^Network=acme\\.network$/m')
        ->not->toContain('Network=proxy')
        ->toContain('PublishPort=127.0.0.1:19000:8000')
        ->toContain("Notify=healthy\nHealthStartupCmd=")
        ->toContain('HealthStartupInterval=1s');
})->with(['development', 'production']);

it('keeps services running all the time, ready once healthy', function (string $preset) {
    $this->artisan('podman:generate', ['preset' => $preset])->assertExitCode(0);

    expect(File::get("{$this->publishPath}/{$preset}/pgsql.quadlets"))
        ->not->toContain('StopWhenUnneeded=')
        ->toContain("Notify=healthy\nHealthStartupCmd=pg_isready -q -h 127.0.0.1 -U \"\$\$POSTGRES_USER\" -d postgres")
        ->toContain('HealthCmd=pg_isready -q -h 127.0.0.1 -U "$$POSTGRES_USER" -d postgres')
        ->and(File::get("{$this->publishPath}/{$preset}/rustfs.quadlets"))
        ->not->toContain('StopWhenUnneeded=')
        ->and(File::get("{$this->publishPath}/{$preset}/typesense.quadlets"))
        ->not->toContain('StopWhenUnneeded=')
        ->not->toContain('PartOf=');

    foreach (['pgsql', 'mysql', 'mariadb', 'mongodb', 'valkey', 'redis', 'rustfs', 'typesense', 'meilisearch', 'mailpit'] as $service) {
        expect(File::get("{$this->publishPath}/{$preset}/{$service}.quadlets"))
            ->toContain("Notify=healthy\nHealthStartupCmd=");
    }

    foreach (['mailpit', 'reverb'] as $service) {
        expect(File::get("{$this->publishPath}/{$preset}/{$service}.quadlets"))
            ->not->toContain('StopWhenUnneeded=')
            ->not->toContain('PartOf=');
    }
})->with(['development', 'production']);

it('starts the production queue worker and scheduler with the app', function () {
    config(['podman.quadlet_prefix' => 'acme']);

    $this->artisan('podman:generate', ['preset' => 'production'])->assertExitCode(0);

    expect(File::get("{$this->publishPath}/production/app.quadlets"))
        ->toMatch('/^Wants=.*acme-queue\\.container acme-schedule\\.container$/m');
});

it('runs the production queue worker independently of the app, and the scheduler with it', function () {
    $this->artisan('podman:generate', ['preset' => 'production'])->assertExitCode(0);

    $application = config('podman.quadlet_prefix');
    $path = "{$this->publishPath}/production";

    expect(File::get("{$path}/queue.quadlets"))
        ->toContain('WantedBy=default.target')
        ->not->toContain("{$application}.container")
        ->and(File::get("{$path}/schedule.quadlets"))
        ->toContain('artisan schedule:work')
        ->toContain("PartOf={$application}.container")
        ->toContain('Restart=always')
        ->not->toContain('Type=oneshot')
        ->and(File::exists("{$path}/{$application}-schedule.timer"))->toBeFalse();
});

it('removes output left over from a previous generate', function () {
    File::ensureDirectoryExists("{$this->publishPath}/development");
    File::put("{$this->publishPath}/development/stale.quadlets", '');

    $this->artisan('podman:generate', ['preset' => 'development'])->assertExitCode(0);

    expect(File::exists("{$this->publishPath}/development/stale.quadlets"))->toBeFalse()
        ->and(File::exists("{$this->publishPath}/development/app.quadlets"))->toBeTrue();
});

it('never removes preset templates that live in the publish path', function () {
    $presetPath = $this->makePresetPath('stub-preset', ['pgsql']);
    config(['podman.publish_path' => dirname($presetPath)]);

    $this->artisan('podman:generate', ['preset' => 'stub-preset'])->assertExitCode(0);

    expect(File::exists("{$presetPath}/quadlets/pgsql.quadlets"))->toBeTrue();

    File::deleteDirectory(dirname($presetPath));
});

it('generates an app key before building the frontend of the production image', function () {
    $this->artisan('podman:generate', ['preset' => 'production'])->assertExitCode(0);

    $containerfile = File::get("{$this->publishPath}/production/runtimes/Containerfile");

    expect(strpos($containerfile, 'key:generate'))->toBeInt()
        ->toBeLessThan(strpos($containerfile, 'pnpm build'));
});

it('builds the app image on the published FrankenPHP image', function (string $preset, string $image) {
    $this->artisan('podman:generate', ['preset' => $preset])->assertExitCode(0);

    expect(File::get("{$this->publishPath}/{$preset}/runtimes/Containerfile"))
        ->toContain("ARG RUNTIME_IMAGE={$image}\n\nFROM \${RUNTIME_IMAGE}\n")
        ->not->toContain('dunglas/frankenphp');
})->with([
    'production' => ['production', 'ghcr.io/foxws/laravel-frankenphp:php-8.5'],
    'development' => ['development', 'ghcr.io/foxws/laravel-frankenphp:php-8.5-dev'],
]);

it('stops development queue workers with the app', function (string $worker) {
    $this->artisan('podman:generate', ['preset' => 'development'])->assertExitCode(0);

    $application = config('podman.quadlet_prefix');

    expect(File::get("{$this->publishPath}/development/{$worker}.quadlets"))
        ->toContain("PartOf={$application}.container")
        ->not->toContain("BindsTo={$application}.container");
})->with(['queue', 'horizon']);

it('keeps production queue workers running on their own', function (string $worker) {
    $this->artisan('podman:generate', ['preset' => 'production'])->assertExitCode(0);

    $application = config('podman.quadlet_prefix');

    expect(File::get("{$this->publishPath}/production/{$worker}.quadlets"))
        ->not->toContain("PartOf={$application}.container")
        ->toContain("Requires={$application}-pgsql.container {$application}-valkey.container");
})->with(['queue', 'horizon']);

it('renders an installer for the app', function () {
    config(['podman.quadlet_prefix' => 'acme', 'app.name' => 'Acme']);

    $this->artisan('podman:generate', ['preset' => 'installer'])->assertExitCode(0);

    $runtimes = "{$this->publishPath}/installer/runtimes";

    expect(File::get("{$runtimes}/Containerfile"))
        ->toContain('FROM ghcr.io/foxws/laravel-installer:1')
        ->toContain('podman build -t acme-installer')
        ->and(File::get("{$runtimes}/installer/manifest.yml"))
        ->toContain('name: "Acme"')
        ->toContain('container: systemd-acme')
        ->and(File::get("{$runtimes}/installer/finish.md"))
        ->toContain('lpod acme status');
});
