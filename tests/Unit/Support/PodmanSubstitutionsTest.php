<?php

declare(strict_types=1);

use Foxws\Podman\Support\PodmanSubstitutions;

beforeEach(function () {
    $this->substitutions = new PodmanSubstitutions;

    config(['app.url' => 'https://laravel.test', 'podman.quadlet_prefix' => 'acme']);
});

it('includes the built-in placeholders', function () {
    expect($this->substitutions->all('production'))
        ->toHaveKey('{{appHost}}', 'laravel.test')
        ->toHaveKey('{{application}}', 'acme');
});

it('wraps custom keys without braces', function () {
    config(['podman.substitutions' => ['viteUrl' => 'https://vite.laravel.test']]);

    expect($this->substitutions->apply('VITE_URL={{viteUrl}}', 'production'))
        ->toBe('VITE_URL=https://vite.laravel.test');
});

it('renders a null custom value as an empty string', function () {
    config(['podman.substitutions' => ['{{mailHost}}' => null]]);

    expect($this->substitutions->apply('MAIL={{mailHost}}', 'production'))->toBe('MAIL=');
});

it('resolves built-in placeholders inside custom values', function () {
    config(['podman.substitutions' => [
        'viteHost' => 'vite.{{appHost}}',
        'viteUpstream' => 'systemd-{{application}}-vite:5173',
    ]]);

    expect($this->substitutions->apply('{{viteHost}} -> {{viteUpstream}}', 'production'))
        ->toBe('vite.laravel.test -> systemd-acme-vite:5173');
});

it('lets a custom value override a built-in placeholder', function () {
    config(['podman.substitutions' => ['application' => 'overridden']]);

    expect($this->substitutions->apply('{{application}}', 'production'))->toBe('overridden');
});

it('points viteUpstream at the development preset unless a substitution overrides it', function () {
    expect($this->substitutions->apply('{{viteUpstream}}', 'development'))->toBe('systemd-acme-vite:5173');

    config(['podman.substitutions' => ['viteUpstream' => 'vite.internal:3000']]);

    expect($this->substitutions->apply('{{viteUpstream}}', 'development'))->toBe('vite.internal:3000');
});

it('renders the container prefix, systemd- by default', function () {
    expect($this->substitutions->apply('{{containerPrefix}}{{application}}', 'production'))->toBe('systemd-acme');

    config(['podman.container_prefix' => 'box-']);

    expect($this->substitutions->apply('{{containerPrefix}}{{application}}', 'production'))->toBe('box-acme');
});

it('points the built-in upstreams at the presets\' services', function () {
    expect($this->substitutions->all('development'))
        ->toHaveKey('{{reverbUpstream}}', 'systemd-acme-reverb:6001')
        ->toHaveKey('{{s3Upstream}}', 'systemd-acme-rustfs:9000')
        ->toHaveKey('{{s3ConsoleUpstream}}', 'systemd-acme-rustfs:9001')
        ->toHaveKey('{{mailUpstream}}', 'systemd-acme-mailpit:8025');
});

it('renders the app port and the app container as its upstream', function () {
    config(['podman.port' => 8010]);

    expect($this->substitutions->all('production'))
        ->toHaveKey('{{appPort}}', '8010')
        ->toHaveKey('{{appUpstream}}', 'systemd-acme:8000');
});
