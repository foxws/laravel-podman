<?php

declare(strict_types=1);

use Foxws\Podman\Exceptions\InvalidAppUrlException;
use Foxws\Podman\Support\PodmanConfig;

beforeEach(function () {
    $this->config = new PodmanConfig;
});

it('resolves the current process uid and gid by default', function () {
    expect($this->config->uid())->toBe(posix_getuid())
        ->and($this->config->gid())->toBe(posix_getgid());
});

it('uses the configured uid and gid when set', function () {
    config(['podman.quadlet_uid' => 2000, 'podman.quadlet_gid' => 2001]);

    expect($this->config->uid())->toBe(2000)
        ->and($this->config->gid())->toBe(2001);
});

it('resolves the domain from the app url', function () {
    config(['app.url' => 'https://example.test']);

    expect($this->config->domain())->toBe('example.test');
});

it('explains that the app url needs a scheme and host', function () {
    config(['app.url' => 'example.test']);

    $this->config->domain();
})->throws(InvalidAppUrlException::class, 'APP_URL must be a full URL with a scheme and host');

it('kebab-cases the configured quadlet prefix', function () {
    config(['podman.quadlet_prefix' => 'My App']);

    expect($this->config->prefix())->toBe('my-app');
});

it('defaults selinux volume mapping to true', function () {
    expect($this->config->shouldUseSelinuxVolumeMapping())->toBeTrue();
});

it('disables selinux volume mapping when configured', function () {
    config(['podman.selinux_volume_mapping' => false]);

    expect($this->config->shouldUseSelinuxVolumeMapping())->toBeFalse();
});

it('defaults enabled to true', function () {
    expect($this->config->isEnabled())->toBeTrue();
});

it('disables when configured', function () {
    config(['podman.enabled' => false]);

    expect($this->config->isEnabled())->toBeFalse();
});

it('splits the configured comma-separated presets into an array', function () {
    config(['podman.presets' => 'production,development']);

    expect($this->config->defaultPresets())->toBe(['production', 'development']);
});

it('accepts the configured presets as a plain array', function () {
    config(['podman.presets' => ['production', 'development']]);

    expect($this->config->defaultPresets())->toBe(['production', 'development']);
});

it('trims whitespace and drops empty entries from the configured presets', function () {
    config(['podman.presets' => ' production ,, development ']);

    expect($this->config->defaultPresets())->toBe(['production', 'development']);
});

it('returns no default presets when none are configured', function () {
    config(['podman.presets' => '']);

    expect($this->config->defaultPresets())->toBe([]);
});

it('splits the configured comma-separated s3 buckets into an array', function () {
    config(['podman.s3_buckets' => 'local,conversions,secrets']);

    expect($this->config->s3Buckets())->toBe(['local', 'conversions', 'secrets']);
});

it('accepts the configured s3 buckets as a plain array', function () {
    config(['podman.s3_buckets' => ['local', 'conversions', 'secrets']]);

    expect($this->config->s3Buckets())->toBe(['local', 'conversions', 'secrets']);
});

it('returns no s3 buckets when none are configured', function () {
    config(['podman.s3_buckets' => '']);

    expect($this->config->s3Buckets())->toBe([]);
});

it('splits the configured comma-separated s3 cors buckets into an array', function () {
    config(['podman.s3_cors_buckets' => 'conversions,secrets']);

    expect($this->config->s3CorsBuckets())->toBe(['conversions', 'secrets']);
});

it('returns no s3 cors buckets when none are configured', function () {
    config(['podman.s3_cors_buckets' => '']);

    expect($this->config->s3CorsBuckets())->toBe([]);
});

it('uses the user service manager unless the units are installed as root', function () {
    config(['podman.quadlet_uid' => 1000]);

    expect($this->config->systemctl())->toBe('systemctl --user');

    config(['podman.quadlet_uid' => 0]);

    expect($this->config->systemctl())->toBe('systemctl');
});

it('resolves the upstream of a service or the app container', function () {
    config(['podman.quadlet_prefix' => 'acme']);

    expect($this->config->serviceUpstream('reverb', 6001))->toBe('systemd-acme-reverb:6001')
        ->and($this->config->serviceUpstream(null, 8000))->toBe('systemd-acme:8000');
});

it('uses the configured container prefix for service upstreams', function () {
    config(['podman.quadlet_prefix' => 'acme', 'podman.container_prefix' => '']);

    expect($this->config->containerPrefix())->toBe('')
        ->and($this->config->serviceUpstream('reverb', 6001))->toBe('acme-reverb:6001');
});

it('publishes the app on port 8000 unless another is configured', function () {
    expect($this->config->port())->toBe(8000);

    config(['podman.port' => '8010']);

    expect($this->config->port())->toBe(8010);
});
