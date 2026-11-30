# Laravel Podman

[![Latest Version on Packagist](https://img.shields.io/packagist/v/foxws/laravel-podman.svg?style=flat-square)](https://packagist.org/packages/foxws/laravel-podman)
[![GitHub Tests Action Status](https://github.com/foxws/laravel-podman/actions/workflows/run-tests.yml/badge.svg)](https://github.com/foxws/laravel-podman/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://github.com/foxws/laravel-podman/actions/workflows/fix-php-code-style-issues.yml/badge.svg)](https://github.com/foxws/laravel-podman/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/foxws/laravel-podman.svg?style=flat-square)](https://packagist.org/packages/foxws/laravel-podman)

The parts of running a Laravel app in [Podman Quadlet](https://docs.podman.io/en/latest/markdown/podman-systemd.unit.5.html) containers that must live in the app itself:

- **`php artisan podman:idle`** succeeds once the app has no work in progress: no queued, running or delayed jobs, no busy Horizon supervisor, no other client's query or transaction, and no Scout indexing. [Pods](https://github.com/foxws/pods) runs it as the idle command of suspend, which pauses the queue worker or Horizon while nobody visits the app.
- **`CaddySites` and `CaddyRoutes`** let the app's own FrankenPHP Caddy serve Reverb, Mailpit and S3 under the app's hostnames, or under paths of its domain.
- **A starting page for a paused Vite**: in development, a page that reloads itself, instead of an error, while Pods' suspend starts the Vite dev server again. See [Pausing Vite](https://foxws.nl/laravel-podman/vite).

Your app's Quadlets live in its own repository, as plain files, like a `docker-compose.yml`. [Pods](https://github.com/foxws/pods) installs them from Git and manages them on one or more hosts, with [lpod](https://github.com/foxws/lpod) on each host.

Upgrading from an earlier major version? Up to 7.x, this package rendered Quadlets from presets. See [UPGRADING.md](UPGRADING.md).

## Installation

```bash
composer require foxws/laravel-podman
```

Install it as a regular dependency, not with `--dev`: Pods runs `podman:idle` inside your production containers, which are built without dev dependencies.

## Usage

Add a `suspend` block to your app's `pods.yml`, with the queue worker or Horizon as the containers to pause and `podman:idle` as the idle command:

```yaml
suspend:
    containers: [my-app-queue]
    after: 15min
    idle_command:
        container: my-app-queue
        command: php -d variables_order=EGPCS /app/artisan podman:idle
```

Run it yourself to see what keeps the app busy:

```bash
php artisan podman:idle
php artisan podman:idle --services=queue,database
```

The documentation is at [foxws.nl/laravel-podman](https://foxws.nl/laravel-podman): [`podman:idle` and its checks](https://foxws.nl/laravel-podman/commands), and [Caddy in the app](https://foxws.nl/laravel-podman/caddy).

## Testing

```bash
composer test
```

## Links

- [CHANGELOG](CHANGELOG.md)
- [Upgrade guide](UPGRADING.md)
- [Security policy](../../security/policy)
- [foxws/pods](https://github.com/foxws/pods), which runs the idle check
- [Podman Quadlet reference](https://docs.podman.io/en/latest/markdown/podman-systemd.unit.5.html)

## Credits

- [francoism90](https://github.com/foxws)
- [All Contributors](../../contributors)
- [Spatie](https://spatie.be): the idle checks follow the design of [spatie/laravel-health](https://github.com/spatie/laravel-health)'s checks

AI, specifically [Claude](https://claude.com/product/claude-code), was used to help build this package. All AI-assisted output is reviewed by me, and I retain final say over everything that is implemented and released.

## License

MIT. See [License File](LICENSE.md).
