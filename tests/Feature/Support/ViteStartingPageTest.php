<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/page', fn (): string => Blade::render("@vite('resources/js/app.js')"));
    Route::get('/broken', fn () => throw new RuntimeException('Something else broke.'));
});

it('shows a page that reloads itself while Vite is paused, in development', function () {
    app()->detectEnvironment(fn (): string => 'local');

    $this->get('/page')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '2')
        ->assertSee('<meta http-equiv="refresh" content="2">', false)
        ->assertSee('Starting…');
});

it('shows the page when it is turned on outside development', function () {
    config(['podman.vite.starting_page' => true]);

    $this->get('/page')->assertStatus(503)->assertSee('Starting…');
});

it('leaves a missing Vite manifest to Laravel in production', function () {
    app()->detectEnvironment(fn (): string => 'production');

    $this->get('/page')->assertStatus(500)->assertDontSee('Starting…');
});

it('leaves a missing Vite manifest to Laravel when it is turned off', function () {
    app()->detectEnvironment(fn (): string => 'local');
    config(['podman.vite.starting_page' => false]);

    $this->get('/page')->assertStatus(500)->assertDontSee('Starting…');
});

it('leaves JSON requests and other errors to Laravel', function () {
    config(['podman.vite.starting_page' => true]);

    $this->getJson('/page')->assertStatus(500);
    $this->get('/broken')->assertStatus(500)->assertDontSee('Starting…');
});
