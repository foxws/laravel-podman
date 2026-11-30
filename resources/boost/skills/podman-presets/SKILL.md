---
name: podman-presets
description: Customize foxws/laravel-podman presets and Quadlet templates, such as swapping the database or cache, adding a service, setting memory limits, editing the Containerfile, and using placeholders. Use when changing how the app's Podman containers are defined.
---

# Customizing Podman presets

`foxws/laravel-podman` renders preset templates into Podman Quadlet files. Settings live in `config/podman.php`.

**Ask first:** Never run a command that deletes or overwrites data without the user's explicit confirmation first, such as `podman volume rm`, `lpod remove`, `podman secret rm` or `podman:publish --force`. Swapping the database or cache starts with a new, empty volume; leave the old one for the user to remove once they've moved their data. See "Destructive commands" in the `podman-lpod` skill for the full list.

## How it fits together

- A preset is a folder with `quadlets/` (`*.quadlets` files) and `runtimes/` (`Containerfile`, `entrypoint.sh`, PHP ini, Caddy files).
- Presets: `development` (working copy mounted), `production` (code baked into the image), `devcontainer`, `s3`, `installer`. The app and its services run all the time; Pods' suspend pauses the workers when quiet, with `podman:idle` as its idle command.
- Your own presets live in `stubs_path` (default `containers/stubs/{preset}`). If one exists there, it replaces the bundled preset completely; files are not merged.
- Rendered output goes to `publish_path` (default `podman/`). **Never edit or commit `podman/`**: it's overwritten on every generate. Edit `containers/stubs/` instead.

## Workflow

```bash
php artisan podman:publish production    # copy templates to containers/stubs/ (once)
# edit containers/stubs/production/...
php artisan podman:generate production   # render to podman/
lpod install production/app.quadlets --replace
lpod my-app restart
```

In the package's devcontainer, run the Artisan steps yourself and give the `lpod` steps to the user to run on the host (see the `podman-lpod` skill). `podman:setup` renders all presets in the `presets` config. `podman:publish --force` overwrites templates you already published, so don't use it without asking.

## Quadlet file format

One `.quadlets` file holds several units. Each starts with a `# FileName=` line, separated by `---`:

```ini
# FileName={{application}}-valkey
[Unit]
Description=Valkey container

[Container]
Image=docker.io/valkey/valkey:9
Volume={{application}}-valkey.volume:/data:rw,Z,U
Network={{application}}.network

[Service]
Restart=always
---
# FileName={{application}}-valkey
[Volume]
VolumeName={{application}}-valkey
```

## Placeholders

| Placeholder | Value |
| --- | --- |
| `{{application}}` | `quadlet_prefix`, kebab-cased (default `APP_NAME`) |
| `{{containerPrefix}}` | `container_prefix` (default `systemd-`), Quadlet's prefix for container and network names |
| `{{appEnv}}`, `{{appName}}`, `{{appUrl}}` | `app.env`, `app.name`, `app.url` |
| `{{appHost}}` | Host part of `app.url` |
| `{{appUid}}`/`{{appGid}}` | `quadlet_uid`/`quadlet_gid` |
| `{{workingPath}}` | `working_path` (project path on the host) |
| `{{configPath}}` | `config_path` (defaults to `working_path`) |
| `{{runtimePath}}` | The preset's rendered `runtimes/` folder |
| `{{systemctl}}` | `systemctl --user`, or `systemctl` when `quadlet_uid` is `0` (root) |
| `{{appUpstream}}` | The app container on the app's network: `systemd-{app}:8000` |
| `{{appPort}}` | `port` (`PODMAN_PORT`, default 8000): the app's publish on `127.0.0.1` |
| `{{viteHost}}`, `{{reverbHost}}`, `{{s3Host}}`, `{{s3ConsoleHost}}`, `{{mailHost}}` | `vite.`, `ws.`, `s3.`, `fs.`, `mail.` + `{{appHost}}` |
| `{{viteUpstream}}`, `{{reverbUpstream}}`, `{{s3Upstream}}`, `{{s3ConsoleUpstream}}`, `{{mailUpstream}}` | The presets' services: `systemd-{app}-vite:5173`, `-reverb:6001`, `-rustfs:9000`, `-rustfs:9001`, `-mailpit:8025` (web UI) |
| `{{scheduleCalendar}}` | One `OnCalendar=` line per time a task in the app's schedule is due (at :00), plus a wake-up 30 seconds before each (at :30, after which `schedule.quadlets` waits for the due minute), or `OnCalendar=*-*-* *:*:00` when it can't be expressed (sub-minute tasks, `L`/`W`/`#`, UTC offsets) |

Add your own in `config/podman.php`, usually from `.env` so templates and the app read the same values. Braces are optional, `null` renders as an empty string, and values may contain built-in placeholders (not custom ones). They also override built-in placeholders:

```php
'substitutions' => [
    'apiEndpoint' => env('API_ENDPOINT'),
    'viteUrl' => env('VITE_HMR_URL', 'https://vite.{{appHost}}'),
    'searchUpstream' => '{{containerPrefix}}{{application}}-typesense:8108',
],
```

## Common tasks

### Swap the database or cache

Available per category (default first): database `pgsql`, `mariadb`, `mysql`, `mongodb`; cache `valkey`, `redis`, `memcached`; search `typesense`, `meilisearch`. Use one per category.

The app depends on them explicitly in `app.quadlets`:

```ini
[Unit]
Requires={{application}}-mysql.container {{application}}-redis.container
After={{application}}-mysql.container {{application}}-redis.container
```

Then regenerate, install the new service and `app.quadlets` with `--replace`, and update `.env` (`DB_CONNECTION`, `DB_HOST`, `REDIS_HOST`, ...). Quadlet names containers `systemd-{unit}`, so the host is e.g. `systemd-my-app-mysql`.

Dependency directives:

- `Requires=`: hard dependency. `Wants=`: soft dependency. `After=`: start order only. `PartOf=`: stop or restart with the target.
- Don't use `BindsTo=` on the app: a sidecar's restart would take the app down with it.
- In `development`, `queue`/`horizon` are `PartOf=` the app and stop and restart with it. To keep one running, replace its app `After=`/`PartOf=` with `Requires=`/`After=` on the database and cache, as in `production`.

### Add a service

Create `containers/stubs/{preset}/quadlets/my-service.quadlets` in the format above, then run `podman:generate` and `lpod install {preset}/my-service.quadlets`.

To start it with the app, add it to the app's `Wants=` line, and to `After=` when the app needs it on its first request (storage, search). If queue workers use it, add it to their `Wants=` and `After=` too.

If it can have work in progress while the workers would be paused, write an `IdleCheck` for it (`name()`, `isEnabled()`, `run()`) and add it to the `idle.checks` config list or `app(PodmanIdle::class)->checks([...])`. `podman:idle` then runs it; `podman:idle --services=its-name` runs it alone.

### Memory limit

Add `Memory=1G` under `[Container]` in that service's `.quadlets` file, then regenerate and reinstall it.

### Hostnames and HTTPS

There's no proxy preset since 8.0: put a proxy such as Pods' in front, which reaches the app and its services on the app's network (`{{application}}.network`). The app's own Caddy (FrankenPHP) can serve the other services under the app's hostnames with `PodmanCaddySites` (see docs/customizing.md), so a proxy only needs to route the app.

To serve Reverb or Mailpit under a path of the app's domain (`/ws`, `/mail`) instead of a subdomain, build `CADDY_SERVER_EXTRA_DIRECTIVES` in `config/octane.php` with `PodmanCaddyRoutes::make()->route($path, $host, $port)` (Reverb, stripped path, plus Echo's `wsPath`) and `->route(..., stripPrefix: false)` (Mailpit, with `MP_WEBROOT` set to the same path). Keep S3, the RustFS console and Vite on subdomains: signed S3 URLs and Vite's modules break under a path. See docs/customizing.md "Paths instead of subdomains".

### Plain systemd units

Files in a custom preset's `systemd/` folder are plain systemd units, rendered as `{application}-{file}`. Files with `@.` in their name keep it, and `.d` folders render as drop-ins with placeholders in their name. No bundled preset has any since 8.0.

### Extra PHP extensions or packages

Edit `containers/stubs/{preset}/runtimes/Containerfile`, or pass the `PHP_EXTENSIONS` build arg (space-separated `install-php-extensions` names, e.g. `BuildArg=PHP_EXTENSIONS=mongodb` under `[Build]`).

The `production` and `development` Containerfiles start `FROM ${RUNTIME_IMAGE}`, `ghcr.io/foxws/laravel-frankenphp:php-8.5` (`:php-8.5-dev` for development), which already has FrankenPHP, `apcu bcmath exif ffi gd igbinary imagick inotify intl opcache pcntl pdo_pgsql redis sockets uv zip` (plus `xdebug` in `-dev`), Composer, Node.js, pnpm, the PostgreSQL client and the `docker` user. Don't add those again. For PHP 8.4 set `BuildArg=RUNTIME_IMAGE=ghcr.io/foxws/laravel-frankenphp:php-8.4`. For other Node.js or PostgreSQL versions, build the package's `images/frankenphp/Containerfile` with `--build-arg NODE_VERSION=`/`POSTGRES_VERSION=` and point `RUNTIME_IMAGE` at it. Don't add `EXPOSE` or `HEALTHCHECK` to the Containerfiles: the quadlets set ports and health checks.

## Config keys

`PODMAN_QUADLET_PREFIX`, `PODMAN_CONTAINER_PREFIX`, `PODMAN_STUBS_PATH`, `PODMAN_WORKING_PATH` (override once with `podman:generate --working-path=`), `PODMAN_CONFIG_PATH`, `PODMAN_QUADLET_UID`/`_GID`, `PODMAN_PUBLISH_PATH`, `PODMAN_SELINUX_VOLUME_MAPPING` (turn off on hosts without SELinux), `PODMAN_DEFAULT_PRESETS`, `PODMAN_PORT`.
