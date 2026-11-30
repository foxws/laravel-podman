<?php

declare(strict_types=1);

namespace Foxws\Podman\Support\Vite;

use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * A page that reloads itself while the Vite dev server starts, in place of the error Laravel throws
 * without it. When Pods' suspend pauses Vite, the Laravel Vite plugin removes public/hot, so the
 *
 * @vite directive looks for a production build, which development doesn't have. The visit that
 * gets this page wakes Vite, which writes public/hot again within seconds.
 */
class ViteStartingPage
{
    public const int RetryAfter = 2;

    /**
     * The page, for a browser's request that failed for want of Vite, or null to leave the error to Laravel.
     */
    public function render(Throwable $exception, Request $request): ?Response
    {
        if (! $this->enabled() || $request->expectsJson() || ! $this->missesVite($exception)) {
            return null;
        }

        return new Response($this->html(), 503, [
            'Retry-After' => (string) self::RetryAfter,
            'Cache-Control' => 'no-store',
        ]);
    }

    protected function html(): string
    {
        $retryAfter = self::RetryAfter;

        return <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <meta http-equiv="refresh" content="{$retryAfter}">
                <title>Starting…</title>
                <style>
                    :root { color-scheme: light dark; font-family: system-ui, sans-serif; }
                    body { display: grid; min-height: 100vh; margin: 0; place-items: center; }
                    main { max-width: 28rem; padding: 1.5rem; text-align: center; }
                    p { opacity: .7; }
                </style>
            </head>
            <body>
                <main>
                    <h1>Starting…</h1>
                    <p>The Vite dev server was paused while nobody visited. It's starting again, and this page reloads by itself.</p>
                </main>
            </body>
            </html>
            HTML;
    }

    /**
     * Only in development by default: in production a missing manifest is a broken build, not a sleeping server.
     */
    protected function enabled(): bool
    {
        return (bool) (config('podman.vite.starting_page') ?? app()->isLocal());
    }

    /**
     * Blade wraps what @vite throws in a ViewException, so the cause can be a few exceptions down.
     */
    protected function missesVite(Throwable $exception): bool
    {
        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof ViteManifestNotFoundException) {
                return true;
            }
        }

        return false;
    }
}
