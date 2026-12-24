# Changelog

All notable changes to `laravel-podman` will be documented in this file.

## 8.2.0 - 2026-12-24

- `podman:idle` stays busy when Meilisearch answers with an error, such as for a wrong key, and names the status. Before, that counted as idle, so suspend could pause the workers during indexing. A Meilisearch that's asleep (no connection, or a 502, 503 or 504 from a proxy) still counts as idle.

**Upgrading:** an app with a wrong Meilisearch key is no longer suspended until the key is fixed.

### What's Changed

* Stay busy when Meilisearch refuses the idle check by @francoism90 in https://github.com/foxws/laravel-podman/pull/92

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/8.1.0...8.2.0

## 8.1.0 - 2026-11-30

### What's Changed

* Show a starting page while a paused Vite starts again by @francoism90 in https://github.com/foxws/laravel-podman/pull/87

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/8.0.0...8.1.0

## 8.0.0 - 2026-11-30

This release keeps only what must live in your app: `php artisan podman:idle` with its checks, and the Caddy helpers, renamed to `CaddySites` and `CaddyRoutes`. Your app's Quadlets now live in its own repository as plain files, and [Pods](https://github.com/foxws/pods) 2.0 installs them from Git and manages them, with its own proxy. Pods' suspend pauses the queue worker or Horizon while nobody visits the app, with `podman:idle` as its idle command.

Removed:

- the presets, and `podman:setup`, `podman:publish`, `podman:generate` and `podman:s3-setup`;
- on-demand and its idle check: the app and its services run all the time;
- the `proxy` preset and the scheduler timer;
- every config key except `idle`;
- the FrankenPHP and devcontainer image builds. Existing tags stay on the registry but get no updates.

Stay on 7.x if you still render your Quadlets with this package. To move on, see [UPGRADING.md](https://github.com/foxws/laravel-podman/blob/main/UPGRADING.md#from-7-to-8).

### What's Changed

* Pin GitHub Actions to commit SHAs by @francoism90 in https://github.com/foxws/laravel-podman/pull/85
* Keep only the idle check and the Caddy helpers by @francoism90 in https://github.com/foxws/laravel-podman/pull/86 (including #84, removing on-demand, the proxy preset and the scheduler timer)

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/7.0.0...8.0.0

## 7.0.0 - 2026-11-19

This release requires PHP 8.5 or newer and Laravel 13. PHP 8.4 and Laravel 11 and 12 are no longer supported, and PHP 8.6 is now tested in CI. Stay on 6.x if you still run PHP 8.4 or an older Laravel version. The FrankenPHP images are unchanged and still built for PHP 8.5 and 8.4.

### What's Changed

* Drop PHP 8.4 and add PHP 8.6 by @francoism90 in https://github.com/foxws/laravel-podman/pull/81

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.6.1...7.0.0

## 6.6.1 - 2026-11-08

The FrankenPHP image (`ghcr.io/foxws/laravel-frankenphp`) has `cwebp` now. It already had the other image optimizers [spatie/image-optimizer](https://github.com/spatie/image-optimizer) runs (`jpegoptim`, `optipng`, `pngquant`, `gifsicle`, `avifenc` and `svgo`), but without `cwebp` it skipped WebP images without an error. Rebuild the app's image to pick it up. Apps that installed `webp` in their own Containerfile can drop it.

### What's Changed

* Add cwebp to the FrankenPHP image by @francoism90 in https://github.com/foxws/laravel-podman/pull/80

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.6.0...6.6.1

## 6.6.0 - 2026-11-08

The `production` and `development` images are built on `ghcr.io/foxws/laravel-frankenphp`, a prebuilt FrankenPHP image with the PHP extensions, Composer, Node.js, pnpm, the PostgreSQL client and the `docker` user. Building the app no longer runs those `apt-get` and `install-php-extensions` layers: it pulls the image, copies the app in and builds it. `php-8.5` is the `production` base, and `php-8.5-dev` adds `php.ini-development`, Xdebug and Playwright's browser deps for `development`. There are `php-8.4` and `php-8.4-dev` tags too, and release tags such as `php-8.5-6.6.0` to pin one. The image is rebuilt every week for FrankenPHP, PHP and Debian updates. See docs/runtime.md.

The image is the official `dunglas/frankenphp` image flattened into a `FROM scratch` image, so it doesn't inherit its exposed ports (80, 443, 443/udp and 2019), health check or entrypoint. `podman ps` no longer lists those ports on every container. `install-php-extensions` and the `PHP_EXTENSIONS` build arg still work on top of it.

Unpublished presets only need `podman:generate` and a rebuild. Published `production` and `development` presets keep building on `dunglas/frankenphp` until you move them over. The `FRANKENPHP_VERSION`, `NODE_VERSION` and `POSTGRES_VERSION` build args are gone from the app's Containerfile. For PHP 8.4, set `BuildArg=RUNTIME_IMAGE=ghcr.io/foxws/laravel-frankenphp:php-8.4`. See UPGRADING.md.

### What's Changed

* Build the production and development images on a shared FrankenPHP runtime by @francoism90 in https://github.com/foxws/laravel-podman/pull/79

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.5.0...6.6.0

## 6.5.0 - 2026-11-08

The `production` scheduler timer only fires in the minutes a task is due, instead of every minute. `podman:generate` reads the app's schedule and renders one `OnCalendar=` line per due time into the new `{{scheduleCalendar}}` placeholder, plus a wake-up 30 seconds before each, so the database and cache are ready in time. An hourly task and a nightly one now wake the stack about 25 times a day instead of 1440. The timer keeps running while the app sleeps, so scheduled tasks run on time instead of waiting for the next request. See "The scheduler while sleeping" in docs/ondemand.md.

Regenerate and reinstall the timer whenever the schedule changes, for example as a deploy step. It falls back to every minute for sub-minute tasks, cron syntax systemd can't express (`L`, `W`, `#`) and UTC offset timezones. The wait after a wake-up needs systemd 248 or later.

Published `production` presets keep firing every minute, as before, until `systemd/schedule.timer` uses `{{scheduleCalendar}}` and `quadlets/schedule.quadlets` has the new `ExecStartPre=`. The idle check now only stops a scheduler timer that fires every minute, and runs between :10 and :25. See UPGRADING.md.

The `proxy` preset only uses Caddy's local certificates when `app.env` is `local`, through the new `{{proxyCerts}}` placeholder. Elsewhere, Caddy gets Let's Encrypt certificates, as the docs describe. Make sure the domain points at the host and ports 80 and 443 are reachable, or set the `proxyCerts` substitution to `local_certs` to keep the old behavior. Published proxy presets keep their literal `local_certs`.

The Boost skills ask for confirmation before any command that deletes or overwrites data, such as `podman volume rm`, `podman system prune` or `podman secret rm`.

### What's Changed

* Ask before destructive commands in the Boost skills by @francoism90 in https://github.com/foxws/laravel-podman/pull/78
* Fire the scheduler timer only when a task is due by @francoism90 in https://github.com/foxws/laravel-podman/pull/77
* Only use Caddy's local certificates in the local environment by @francoism90 in https://github.com/foxws/laravel-podman/pull/71

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.4.2...6.5.0

## 6.4.2 - 2026-11-02

### What's Changed

* Keep build caches out of the images by @francoism90 in https://github.com/foxws/laravel-podman/pull/76

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.4.1...6.4.2

## 6.4.1 - 2026-10-31

### What's Changed

* Add Caddy example for an external proxy by @francoism90 in https://github.com/foxws/laravel-podman/pull/73
* Expose container ports per quadlet instead of in the image by @francoism90 in https://github.com/foxws/laravel-podman/pull/74

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.4.0...6.4.1

## 6.4.0 - 2026-10-25

The idle check is a systemd template now, shared by every on-demand app on the host. The `ondemand` preset renders `laravel-idle@.timer` and `laravel-idle@.service` instead of each app's `my-app-idle.timer` and `my-app-idle.service`. Each app's settings (`idle_workers`, `container_prefix`, `ondemand.enabled`) go in the drop-in `laravel-idle@my-app.service.d/idle.conf`, and the socket starts `laravel-idle@my-app.timer`. See "The idle check" in docs/ondemand.md.

Installing it needs [lpod v3.1.0](https://github.com/foxws/lpod/releases/tag/v3.1.0) or later. Run `lpod remove my-app-idle.timer` to remove the old units, then reinstall the socket with `--replace`. Apps on one host share the template, so upgrade them together. See UPGRADING.md.

`PodmanRenderedPreset` has a new `systemdDropIns` list and `systemdTemplates()` method, and `systemdUnitsOfType()` leaves templates out. Code that installs rendered presets itself must copy the drop-in folders too.

### What's Changed

* Share the idle check between apps as a systemd template by @francoism90 in https://github.com/foxws/laravel-podman/pull/72

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.3.0...6.4.0

## 6.3.0 - 2026-10-23

Templates no longer assume one stack. The `proxy` preset's site now routes the app and its `vite.`, `ws.`, `s3.`, `fs.` and `mail.` subdomains entirely through placeholders, such as `{{viteHost}}` and `{{viteUpstream}}`. Change a host or upstream in `substitutions` without publishing the preset, for example `'viteHost' => env('VITE_HMR_HOST', 'vite.{{appHost}}')`. In `substitutions` the braces are optional, `null` renders as an empty string, and values may use built-in placeholders.

`container_prefix` (`PODMAN_CONTAINER_PREFIX`, default `systemd-`) covers units that set `ContainerName=` or `NetworkName=`, and `PodmanCaddyRoutes` serves services such as Reverb or Mailpit under a path of the app's domain through FrankenPHP's `CADDY_SERVER_EXTRA_DIRECTIVES`. See "Placeholders" and "Paths instead of subdomains" in docs/customizing.md.

Nothing breaks: generated files, published presets and published configs keep working. `proxy_prefix` and `PodmanConfig::proxy()` are deprecated in favour of the `proxy` substitution; a published `proxy_prefix` is still read. See UPGRADING.md.

### What's Changed

* Generate placeholders from config instead of assuming the stack by @francoism90 in https://github.com/foxws/laravel-podman/pull/70

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.2.0...6.3.0

## 6.2.0 - 2026-10-22

The `development` preset's Horizon now runs `horizon:listen`, so it restarts when a file in `config/horizon.php`'s `watch` list changes, like the app's Octane `--watch`. It needs Horizon 5.43 or later, the `chokidar` npm package, and a `watch` key in published Horizon configs (configs published before 5.43 lack it). A restart stops the jobs in progress; to keep long jobs running while you edit code, change the command in `development/horizon.quadlets` back to `artisan horizon`. See "Replacing the queue worker with Horizon" in docs/customizing.md. `production` is unchanged.

### What's Changed

* Shorten the podman-upgrade skill description by @francoism90 in https://github.com/foxws/laravel-podman/pull/68
* Watch for file changes with Horizon in development by @francoism90 in https://github.com/foxws/laravel-podman/pull/69

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.1.0...6.2.0

## 6.1.0 - 2026-10-20

The idle check comes with the `ondemand` preset's socket now, on every host. Installing `my-app-ondemand.socket` also installs and starts `my-app-idle.timer`, with lpod, [laravel-installer](https://github.com/foxws/laravel-installer) or plain `systemctl`. The workers it checks are set with the new `PODMAN_ONDEMAND_IDLE_WORKERS` (default `queue,horizon`). It needs [lpod v3.0.0](https://github.com/foxws/lpod/releases/tag/v3.0.0) or later. See "From 6.0 to 6.1" in UPGRADING.md.

### What's Changed

* Ship the idle check with the on-demand socket by @francoism90 in https://github.com/foxws/laravel-podman/pull/67

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.0.1...6.1.0

## 6.0.1 - 2026-10-16

Fixes for the `ondemand` preset's idle check. It's kept for hosts set up without lpod, such as apps installed with [laravel-installer](https://github.com/foxws/laravel-installer), and it now only runs while the app's `ondemand.socket` is active, like `lpod idle`. It also no longer logs errors for workers the app doesn't have.

### What's Changed

* Keep the ondemand preset's idle check for hosts without lpod by @francoism90 in https://github.com/foxws/laravel-podman/pull/66
* Only stop the workers that run in the idle check by @francoism90 in https://github.com/foxws/laravel-podman/pull/65

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/6.0.0...6.0.1

## 6.0.0 - 2026-10-16

**Breaking:** the presets now name their volumes after the app, without Quadlet's `systemd-` prefix (`my-app-pgsql` instead of `systemd-my-app-pgsql`). Existing installs keep their data in the old volumes; copy it over before reinstalling the units. See [From v5 to v6](https://github.com/foxws/laravel-podman/blob/main/UPGRADING.md#from-v5-to-v6).

New: render presets from code with `PodmanPresetGenerator` (it returns the rendered units, sockets, timers and secrets), a configurable `podman.base_path`, `PodmanSecrets` to create the secrets a preset needs without lpod, and an `installer` preset for [laravel-installer](https://github.com/foxws/laravel-installer).

### What's Changed

* Add a configurable base path and a preset generator by @francoism90 in https://github.com/foxws/laravel-podman/pull/61
* Return the rendered units, sockets, timers and secrets from PodmanPresetGenerator by @francoism90 in https://github.com/foxws/laravel-podman/pull/62
* Add an installer preset by @francoism90 in https://github.com/foxws/laravel-podman/pull/60
* Read each secret's type and target, and create secrets without lpod by @francoism90 in https://github.com/foxws/laravel-podman/pull/63
* [6.x] Name the volumes after the app, without the systemd- prefix by @francoism90 in https://github.com/foxws/laravel-podman/pull/64

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.5.2...6.0.0

## 5.5.2 - 2026-10-14

### What's Changed

* Add Laravel Boost tip to README and docs by @francoism90 in https://github.com/foxws/laravel-podman/pull/59

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.5.1...5.5.2

## 5.5.1 - 2026-10-13

### What's Changed

* Match log, key, archive and Markdown files in subfolders in the dockerignore stubs by @francoism90 in https://github.com/foxws/laravel-podman/pull/58

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.5.0...5.5.1

## 5.5.0 - 2026-10-12

### What's Changed

* Bump Node.js to 26 in the runtime stubs by @francoism90 in https://github.com/foxws/laravel-podman/commit/3ac1b0d
* Install pnpm and yarn with npm instead of Corepack by @francoism90 in https://github.com/foxws/laravel-podman/pull/57

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.4.1...5.5.0

## 5.4.1 - 2026-10-10

### What's Changed

* Stop relabeling and chowning the shared named volumes by @francoism90 in https://github.com/foxws/laravel-podman/pull/56

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.4.0...5.4.1

## 5.4.0 - 2026-10-10

### What's Changed

* Let apps keep extra folders writable with PODMAN_CHOWN_PATHS by @francoism90 in https://github.com/foxws/laravel-podman/pull/55

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.3.4...5.4.0

## 5.3.4 - 2026-10-07

### What's Changed

* Keep workers running while the on-demand app is starting by @francoism90 in https://github.com/foxws/laravel-podman/pull/54

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.3.3...5.3.4

## 5.3.3 - 2026-10-07

### What's Changed

* feat(devcontainer): drop the Z mount flag, render host paths, and keep Podman on the host by @francoism90 in https://github.com/foxws/laravel-podman/pull/53

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.3.2...5.3.3

## 5.3.2 - 2026-10-04

### What's Changed

* Allow --dev when production doesn't run in the package's containers by @francoism90 in https://github.com/foxws/laravel-podman/pull/51
* Run artisan through php instead of frankenphp php-cli by @francoism90 in https://github.com/foxws/laravel-podman/pull/52

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.3.1...5.3.2

## 5.3.1 - 2026-10-02

### Upgrading

The development entrypoint no longer runs `optimize:clear` on every start, so the application cache (rate limiters, locks, `Cache::forever()` values) survives a container restart. It now clears only leftover config, route and event caches. Apps that published the development preset keep the old behaviour until they copy the new block into `containers/stubs/development/runtimes/entrypoint.sh`.

### What's Changed

* Keep the application cache when a development container starts by @francoism90 in https://github.com/foxws/laravel-podman/pull/50

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.3.0...5.3.1

## 5.3.0 - 2026-10-02

### Upgrading

The devcontainer configs now mount only `~/.ssh` by default. The `ai` configs no longer mount `~/.claude`, `~/.claude.json` and `~/.codex`: they're listed as comments, with new `~/.config/gh`, `~/.aws` and `~/.config/cloud` mounts. Uncomment the ones you use when you copy a regenerated config. See [UPGRADING.md](https://github.com/foxws/laravel-podman/blob/main/UPGRADING.md#from-52-to-53).

`PodmanConfig::domain()` now throws `InvalidAppUrlException` when `APP_URL` has no host (e.g. `example.test` without `https://`), instead of a `TypeError`.

### What's Changed

* Make devcontainer host mounts opt-in, and add gh, AWS and Laravel Cloud mounts by @francoism90 in https://github.com/foxws/laravel-podman/pull/47
* docs: add the foxws.nl homepage group and a hero lead by @francoism90 in https://github.com/foxws/laravel-podman/pull/48
* Raise PHPStan to level 8, and explain an APP_URL without a host by @francoism90 in https://github.com/foxws/laravel-podman/pull/49

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.2.0...5.3.0

## 5.2.0 - 2026-10-01

### What's Changed

* feat: add Xdebug to the development image, and copy devcontainer configs by @francoism90 in https://github.com/foxws/laravel-podman/pull/46

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.1.1...5.2.0

## 5.1.1 - 2026-09-30

### What's Changed

* docs: restructure the docs and skills, and fix outdated details by @francoism90 in https://github.com/foxws/laravel-podman/pull/44
* fix: stop the pgsql health check from logging role "root" errors by @francoism90 in https://github.com/foxws/laravel-podman/pull/45

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.1.0...5.1.1

## 5.1.0 - 2026-09-30

### What's Changed

* refactor: make the idle check readable by @francoism90 in https://github.com/foxws/laravel-podman/pull/42
* docs: run the idle check with lpod and install lpod with its installer by @francoism90 in https://github.com/foxws/laravel-podman/pull/43

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.0.1...5.1.0

## 5.0.1 - 2026-09-29

### What's Changed

* fix: keep workers running when a request wakes the app during the idle check by @francoism90 in https://github.com/foxws/laravel-podman/pull/41

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/5.0.0...5.0.1

## 5.0.0 - 2026-09-29

### What's Changed

* feat: let services sleep with the on-demand app by @francoism90 in https://github.com/foxws/laravel-podman/pull/39
* feat!: rename the frankenphp-octane preset to production by @francoism90 in https://github.com/foxws/laravel-podman/pull/40

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/4.0.4...5.0.0

## 4.0.4 - 2026-09-28

### What's Changed

* fix(stubs): stop development queue workers with the on-demand app again by @francoism90 in https://github.com/foxws/laravel-podman/pull/38

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/4.0.3...4.0.4

## 4.0.3 - 2026-09-27

### Fix

**Development queue workers no longer stop when the on-demand app goes idle.** In the `development` preset, the queue worker and Horizon stopped with the app after its idle timeout, which killed any job running longer than 60 seconds. They still start with the app, but now keep running on their own, so imports, exports and media processing finish. They depend on the database and cache instead, as the `frankenphp-octane` workers already did.

To apply it, regenerate `development` and reinstall the worker you use:

```bash
php artisan podman:generate development
lpod install development/queue.quadlets --replace   # or horizon.quadlets
































```
**Published presets:** in `quadlets/queue.quadlets` or `quadlets/horizon.quadlets`, remove `PartOf=`/`After=` on the app, and add:

```ini
Requires={{application}}-pgsql.container {{application}}-valkey.container
After={{application}}-pgsql.container {{application}}-valkey.container
































```
### What's Changed

* fix(stubs): keep development queue workers running while the app is idle by @francoism90 in https://github.com/foxws/laravel-podman/pull/37

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/4.0.2...4.0.3

## 4.0.2 - 2026-09-27

### Fix

**Production image builds fail with "No application encryption key has been specified".** 4.0.0 removed the build-time `key:generate` from the `frankenphp-octane` Containerfile. But the frontend build can boot Laravel: the Wayfinder Vite plugin runs `php artisan wayfinder:generate` during `pnpm build`, and that needs a key. This release restores the step. The key is throwaway: the build-time `.env` is still removed, and your app uses the key from its runtime `.env`.

To apply it, regenerate `frankenphp-octane` and rebuild your image.

**Published presets:** add this after `RUN composer dump-autoload --optimize` in `runtimes/Containerfile`, before the frontend build:

```dockerfile
RUN ${PHP_CLI} key:generate

































```
### What's Changed

* fix(stubs): generate a build-time app key before building the frontend by @francoism90 in https://github.com/foxws/laravel-podman/pull/36

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/4.0.1...4.0.2

## 4.0.1 - 2026-09-27

### Highlights

**Lighter health checks.** The app's `/up` health check used to run every 2 seconds for as long as the app was up. It now polls every second only while the app starts, so cold starts stay just as fast, then checks once a minute after that.

To apply it, regenerate and reinstall the app:

```bash
php artisan podman:generate development   # or frankenphp-octane
lpod install development/app.quadlets --replace


































```
**Published presets:** in `quadlets/app.quadlets`, replace the health lines with these. Your old lines include `HealthInterval=2s` and `HealthStartPeriod=120s`, which are no longer needed:

```ini
Notify=healthy
HealthStartupCmd=curl -fsS -o /dev/null http://127.0.0.1:8000/up
HealthStartupInterval=1s
HealthStartupTimeout=5s
HealthCmd=curl -fsS -o /dev/null http://127.0.0.1:8000/up
HealthInterval=1m
HealthTimeout=5s
HealthRetries=3


































```
**Docs fixes.**

- The README now opens with a features overview.
- The quick starts use lpod's full service names (`lpod my-app-pgsql`, `lpod my-app-vite`).
- The development quick start no longer has a secrets step. That preset has no secrets.

### What's Changed

* docs: lead the README with what the package offers out of the box by @francoism90 in https://github.com/foxws/laravel-podman/pull/35
* perf(stubs): check app health once a minute after startup by @francoism90 in https://github.com/foxws/laravel-podman/pull/34

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/4.0.0...4.0.1

## 4.0.0 - 2026-09-27

### ⚠️ Breaking changes

**On-demand services are now the default.** The app starts on its first request and stops after 10 minutes without traffic, so an idle app no longer uses memory. A systemd socket listens on port `8000` and starts the app through `systemd-socket-proxyd`. Set `PODMAN_ONDEMAND_ENABLED=false` to keep the app running all the time. See [On-demand services](https://foxws.nl/laravel-podman/ondemand).

**Follow [UPGRADING.md](https://github.com/foxws/laravel-podman/blob/main/UPGRADING.md)**, especially if you published presets. Using an AI agent with Laravel Boost? Run `php artisan boost:update` and ask it to upgrade laravel-podman; the new `podman-upgrade` skill covers the steps.

The main changes:

- **Socket install.** Install the socket with `lpod install {preset}/{app}-ondemand.socket`. This needs [lpod v2.1.0](https://github.com/foxws/lpod/releases/tag/v2.1.0) or later.
  
- **Health check.** The app needs a working `GET /up` route (Laravel 11+ has one), and only counts as started once it answers.
  
- **Ports.** The app is published on `127.0.0.1:18000`, and the socket takes port `8000`.
  
- **Sidecars.** They use `PartOf=` instead of `BindsTo=` the app.
  
- **frankenphp-octane workers and scheduler.** The queue worker and Horizon start at boot on their own. The scheduler runs from `{app}-schedule.timer`.
  
- **Pinned images.** Database, cache and proxy images are pinned to the major `latest` pointed to at release:
  
  - `postgres:18`, `mysql:26`, `mariadb:13`, `mongo:8`
  - `valkey:9`, `redis:8`, `memcached:1.6`
  - `meilisearch:v1.54`, `caddy:2`
  
  Check your data's major before reinstalling.
  
- **Image rebuild.** Rebuild the app image once with `lpod {app}-build restart`, so UID/GID reach the build as `BuildArg=`.
  
- **Generated output.** `podman:generate` clears `podman/{preset}/` before rendering.
  
- **API changes.** The empty `Podman` class, its facade and the `Podman` alias are removed. The config readers moved from `PodmanQuadletPath` to `PodmanConfig`.
  

### What's Changed

* feat(stubs)!: on-demand services (scale-to-zero) by default by @francoism90 in https://github.com/foxws/laravel-podman/pull/33

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/3.0.1...4.0.0

## 3.0.1 - 2026-09-25

### ⚠️ Breaking change

The `development` and `frankenphp-octane` presets no longer start Reverb with the app. `reverb.quadlets` still ships, but it's now opt-in, like Horizon since 3.0.0.

**If you run Reverb from the package's stubs,** it no longer starts with the app after you regenerate `app.quadlets`. To keep it, publish the preset and add `{{application}}-reverb.container` to the app's `Wants=` line. See [Adding Reverb](https://foxws.nl/laravel-podman/customizing#adding-reverb).

Apps with published stubs aren't affected.

### What's Changed

* feat(stubs)!: don't start Reverb with the app by default by @francoism90 in https://github.com/foxws/laravel-podman/pull/32

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/3.0.0...3.0.1

## 3.0.0 - 2026-09-25

### ⚠️ Breaking change

The `development` and `frankenphp-octane` presets now start a plain `queue:work` worker (`queue.quadlets`) with the app, instead of Horizon.

**If you run Horizon from the package's stubs,** it no longer starts with the app after you regenerate `app.quadlets`. To keep it, publish the preset and change `queue` back to `horizon` on the app's `Wants=` line. See [Replacing the queue worker with Horizon](https://foxws.nl/laravel-podman/customizing#replacing-the-queue-worker-with-horizon).

Apps with published stubs aren't affected.

### What's Changed

* feat(stubs)!: add a queue worker and start it instead of Horizon by default by @francoism90 in https://github.com/foxws/laravel-podman/pull/30
* docs: link the README to the docs on foxws.nl by @francoism90 in https://github.com/foxws/laravel-podman/pull/31

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.11...3.0.0

## 2.1.11 - 2026-09-23

### What's Changed

* feat: add Laravel LSP support to the devcontainer AI image via `AI_LARAVEL_LSP`, plus docs on enabling the `laravel/agent-skills` plugins by @francoism90 in https://github.com/foxws/laravel-podman/commit/c729308add4f4ad3056609c3f44775e43ea5660e
* feat: add Boost skills for `lpod`, preset customization, and S3 setup, and rewrite the `docs/` prose by @francoism90 in https://github.com/foxws/laravel-podman/commit/0b186fd9a1d1e3c108b6b29bc6e777dbe3a55ef7

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.10...2.1.11

## 2.1.10 - 2026-09-22

### What's Changed

* fix(stubs): stop build-only apt packages and devDependencies from persisting in image layers by @francoism90 in https://github.com/foxws/laravel-podman/pull/29

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.9...2.1.10

## 2.1.9 - 2026-09-21

### What's Changed

* Mount devcontainer workspace at /app by @francoism90 in https://github.com/foxws/laravel-podman/pull/28

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.8...2.1.9

## 2.1.8 - 2026-09-17

### What's Changed

* docs: merge lpod CLI reference from foxws/lpod by @francoism90 in https://github.com/foxws/laravel-podman/pull/27

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.7...2.1.8

## 2.1.7 - 2026-09-16

### What's Changed

* Docs/laravel docs metadata by @francoism90 in https://github.com/foxws/laravel-podman/pull/25
* fix: re-chown /config and /data after corepack so pnpm works as non-root by @francoism90 in https://github.com/foxws/laravel-podman/pull/26

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.6...2.1.7

## 2.1.6 - 2026-09-12

### What's Changed

* Bump react from 19.2.8 to 19.3.0 in /website by @dependabot[bot] in https://github.com/foxws/laravel-podman/pull/23
* Add PodmanCaddySites support class by @francoism90 in https://github.com/foxws/laravel-podman/pull/24

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.5...2.1.6

## 2.1.5 - 2026-09-04

### What's Changed

* fix: enable persistence for redis/valkey dev and frankenphp-octane stubs by @francoism90 in https://github.com/foxws/laravel-podman/pull/22

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.4...2.1.5

## 2.1.4 - 2026-09-03

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.3...2.1.4

## 2.1.3 - 2026-09-03

### What's Changed

* fix: prevent stry-vite from aborting on pnpm's non-interactive TTY check by @francoism90 in https://github.com/foxws/laravel-podman/pull/21

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.2...2.1.3

## 2.1.2 - 2026-08-31

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.1...2.1.2

## 2.1.1 - 2026-08-31

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.1.0...2.1.1

## 2.1.0 - 2026-08-31

### What's Changed

* feat: add AI tooling support to devcontainer setup by @francoism90 in https://github.com/foxws/laravel-podman/pull/20

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/2.0.0...2.1.0

## 2.0.0 - 2026-08-30

### What's Changed

* fix: append .volume to quadlets by @francoism90 in https://github.com/foxws/laravel-podman/pull/19

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.9.0...2.0.0

## 1.9.0 - 2026-08-29

### What's Changed

* Move lpod-setup to foxws/lpod and update documentation by @francoism90 in https://github.com/foxws/laravel-podman/pull/18

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.8.0...1.9.0

## 1.8.0 - 2026-08-27

### What's Changed

* Enhance Devcontainer setup with workflow, configuration, and documentation by @francoism90 in https://github.com/foxws/laravel-podman/pull/17

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.7.2...1.8.0

## 1.7.2 - 2026-08-22

### What's Changed

* feat: docs by @francoism90 in https://github.com/foxws/laravel-podman/pull/9
* Bump actions/deploy-pages from 4 to 5 by @dependabot[bot] in https://github.com/foxws/laravel-podman/pull/14
* Bump actions/upload-pages-artifact from 3 to 5 by @dependabot[bot] in https://github.com/foxws/laravel-podman/pull/13
* Bump pnpm/action-setup from 4 to 6 by @dependabot[bot] in https://github.com/foxws/laravel-podman/pull/12
* Bump actions/checkout from 4 to 7 by @dependabot[bot] in https://github.com/foxws/laravel-podman/pull/11
* Bump actions/setup-node from 4 to 7 by @dependabot[bot] in https://github.com/foxws/laravel-podman/pull/10
* Bump @easyops-cn/docusaurus-search-local from 0.44.6 to 0.55.3 in /website by @dependabot[bot] in https://github.com/foxws/laravel-podman/pull/16

### New Contributors

* @dependabot[bot] made their first contribution in https://github.com/foxws/laravel-podman/pull/14

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.7.1...1.7.2

## 1.7.1 - 2026-08-07

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.7.0...1.7.1

## 1.7.0 - 2026-07-29

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.6.0...1.7.0

## 1.6.0 - 2026-07-29

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.5.0...1.6.0

## 1.5.0 - 2026-07-25

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.4.0...1.5.0

## 1.4.0 - 2026-07-25

### What's Changed

* Set UID and GID for user permissions by @francoism90 in https://github.com/foxws/laravel-podman/pull/8

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.3.0...1.4.0

## 1.3.0 - 2026-07-19

### What's Changed

* Remove bundled lpod and lpod-secrets by @francoism90 in https://github.com/foxws/laravel-podman/pull/7

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.2.0...1.3.0

## 1.2.0 - 2026-07-17

### What's Changed

* feat: custom substitutions support by @francoism90 in https://github.com/foxws/laravel-podman/pull/6

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.1.0...1.2.0

## 1.1.0 - 2026-07-17

### What's Changed

* Use development presets and add dev quadlets by @francoism90 in https://github.com/foxws/laravel-podman/pull/5

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.0.4...1.1.0

## 1.0.3 - 2026-07-16

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.0.2...1.0.3

## 1.0.2 - 2026-07-15

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.0.1...1.0.2

## 1.0.1 - 2026-07-15

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/1.0.0...1.0.1

## 1.0.0 - 2026-07-15

### What's Changed

* feat: add lpod and lpod-setup by @francoism90 in https://github.com/foxws/laravel-podman/pull/4

**Full Changelog**: https://github.com/foxws/laravel-podman/compare/0.0.2...1.0.0
