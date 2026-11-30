# Upgrading

## From 7 to 8

8.0 keeps only what must live in your app: `php artisan podman:idle` with its checks, and the Caddy helpers (`CaddySites`, `CaddyRoutes`). Your app's Quadlets now live in its own repository as plain files, and [Pods](https://github.com/foxws/pods) 2.0 installs them from Git and manages them, with lpod 5 on each host.

Removed:

- **The presets** (`development`, `production`, `devcontainer`, `installer`, `s3`, `ondemand` and `proxy`), and `podman:setup`, `podman:publish`, `podman:generate` and `podman:s3-setup`.
- **On-demand** and its idle check: the app and its services run all the time. Pods' suspend pauses the queue worker or Horizon while nobody visits the app, with `podman:idle` as its idle command.
- **The proxy preset**: Pods has its own proxy, which reaches the app on its own network.
- **The FrankenPHP and devcontainer images** (`ghcr.io/foxws/laravel-frankenphp`, the devcontainer image): they're no longer built here. Existing tags stay on the registry, but get no updates.
- **Every config key but `idle`**, and the Boost skills `podman-presets`, `podman-lpod` and `podman-s3`.

1. **Keep your Quadlets in your repository.** Take the files 7.x rendered (`podman/production`, `podman/development`), split each `.quadlets` file into one file per unit (`# FileName=` names it), and commit them, for example under `containers/quadlets/production`. Then:
    - remove `StopWhenUnneeded=` lines and `Network=proxy.network` (or your proxy's network);
    - replace the on-demand `PublishPort=127.0.0.1:18000:8000` with the port you want, or drop it when only a proxy reaches the app;
    - in production, run the scheduler with `schedule:work` and `Restart=always` instead of the `schedule.timer`, and start it from the app's `Wants=`;
    - replace absolute paths in your home with `%h`, such as `SetWorkingDirectory=%h/projects/my-app` in a development `.build`;
    - for production, build the image in CI, push it to a registry and use `Image=` instead of a `.build`, so a host doesn't need your source. Pods' own [`containers/quadlets`](https://github.com/foxws/pods/tree/main/containers/quadlets) is an example of both.
2. **Add a `pods.yml`** next to them, and install the app in Pods with "Link to Git". To pause the workers when quiet, give it a `suspend` block:

    ```yaml
    suspend:
        containers: [my-app-queue]
        after: 15min
        idle_command:
            container: my-app-queue
            command: php -d variables_order=EGPCS /app/artisan podman:idle
    ```

3. **Remove the old on-demand units** of each app from the host (Pods 2.0 does this for you when it moves an app from on-demand to suspend): `my-app-ondemand.socket`, `my-app-ondemand.service`, and the `laravel-idle@` templates once no app uses them.
4. **If you published `config/podman.php`**, keep only its `idle` block.
5. **The Caddy helpers are renamed:** `Foxws\Podman\Support\PodmanCaddySites` is now `CaddySites`, and `PodmanCaddyRoutes` is now `CaddyRoutes`, in the same namespace. Update the imports in `config/octane.php`; the methods are the same.
6. **Containerfiles built on `ghcr.io/foxws/laravel-frankenphp`** keep working with the last tag. To get updates, build on `dunglas/frankenphp` yourself, as Pods' own `containers/runtimes` does.
7. **S3 buckets**: `podman:s3-setup` is gone. Create buckets with your storage's own tools, or a command of your app, run once as a Pods install step.

## From 6.5 to 6.6

The `production` and `development` images are built on [`ghcr.io/foxws/laravel-frankenphp`](docs/runtime.md), a prebuilt FrankenPHP image with the PHP extensions, Composer, Node.js, pnpm, the PostgreSQL client and the `docker` user. Building the app no longer runs those `apt-get` and `install-php-extensions` layers. The image doesn't inherit the official image's exposed ports (80, 443, 443/udp and 2019), health check or entrypoint, so `podman ps` no longer lists those ports. See [FrankenPHP Image](docs/runtime.md).

If you didn't publish the `production` or `development` preset, regenerate and rebuild (step 2): nothing else changes.

1. If you published the `production` or `development` preset, you can keep its `runtimes/Containerfile` as it is: it still builds on `dunglas/frankenphp`. To move to the new image, take the vendor's `stubs/{preset}/runtimes/Containerfile` and add your changes back to it:
    - Keep your own packages and extensions: `install-php-extensions` and the `PHP_EXTENSIONS` build arg still work on the new image.
    - The `FRANKENPHP_VERSION`, `NODE_VERSION` and `POSTGRES_VERSION` build args are gone from the app's Containerfile. For PHP 8.4, set `BuildArg=RUNTIME_IMAGE=ghcr.io/foxws/laravel-frankenphp:php-8.4` (`php-8.4-dev` for `development`). For other Node.js or PostgreSQL versions, [build the image yourself](docs/runtime.md#building-it-yourself).

2. Regenerate and rebuild the app's image:

    ```bash
    php artisan podman:generate production   # or development
    lpod my-app-build restart
    ```

## From 6.4 to 6.5

The `production` scheduler timer only fires in the minutes a task is due, instead of every minute. `podman:generate` reads the app's schedule and renders one `OnCalendar=` line per due time, plus a wake-up 30 seconds before each, so the database and cache are ready in time. The timer keeps running while the app sleeps, so scheduled tasks run on time instead of waiting for the next request. See [The scheduler while sleeping](docs/ondemand.md#the-scheduler-while-sleeping).

Nothing breaks: a published timer that fires every minute keeps working as before, and the idle check still stops it while the app sleeps.

1. If you published the `production` preset, update two files from the vendor's `stubs/production`:

    - In `systemd/schedule.timer`, replace the `OnCalendar=` line with `{{scheduleCalendar}}`. Keep `AccuracySec=1s`.
    - In `quadlets/schedule.quadlets`, add the `ExecStartPre=` line (and its comment) to `[Service]`. It waits for the due minute after a wake-up. Without it, a wake-up runs `schedule:run` 30 seconds early, when nothing is due, and the trigger at the due minute then runs the tasks.

2. If you published the `ondemand` preset, update `systemd/laravel-idle@.service` and `systemd/laravel-idle@.timer` from the vendor's `stubs/ondemand`, or delete the preset when it has no other changes. The idle check only stops a scheduler timer that fires every minute, and runs between :10 and :25, clear of the scheduler.

3. Regenerate and reinstall:

    ```bash
    php artisan podman:generate production
    php artisan podman:generate ondemand
    lpod install production/my-app-schedule.timer --replace
    lpod install production/schedule.quadlets --replace
    lpod install ondemand/my-app-ondemand.socket --replace
    ```

4. The timer is rendered from the schedule when you run `podman:generate`, so add `podman:generate production` and reinstalling the timer to your deploy steps, or run them after changing the schedule. A task added since then won't run.

The wait needs systemd 248 or later (`systemctl --version`). On older versions, a wake-up runs `schedule:run` early, as in step 1, and the tasks still run at the due minute. The timer fires every minute, as before, when the schedule is empty, has a task that runs every minute or more often, uses `L`, `W` or `#`, or a timezone that's a UTC offset instead of a name.

## From 6.3 to 6.4

The idle check is a systemd template now, shared by every on-demand app on the host: `laravel-idle@.timer` and `laravel-idle@.service` replace each app's `my-app-idle.timer` and `my-app-idle.service`. The socket starts `laravel-idle@my-app.timer`, and the app's workers are in the drop-in `laravel-idle@my-app.service.d/idle.conf`. Installing it needs [`lpod`](docs/lpod.md) v3.1.0 or later. See [The idle check](docs/ondemand.md#the-idle-check).

1. If you published the `ondemand` preset, update it from the vendor's `stubs/ondemand`: `systemd/idle.timer` and `systemd/idle.service` are now `systemd/laravel-idle@.timer`, `systemd/laravel-idle@.service` and `systemd/laravel-idle@{{application}}.service.d/idle.conf`, and the socket `Wants=laravel-idle@{{application}}.timer`. Delete it when it has no other changes.

2. Regenerate the preset, remove the old idle check, and reinstall the socket, for every on-demand app on the host:

    ```bash
    php artisan podman:generate ondemand
    lpod self-update                             # to v3.1.0 or later
    lpod remove my-app-idle.timer                # also removes my-app-idle.service
    lpod install ondemand/my-app-ondemand.socket --replace
    ```

    Without lpod, stop and delete `my-app-idle.*` in `~/.config/systemd/user`, copy `my-app-ondemand.*` and `laravel-idle@*` there (with `cp -r` for the drop-in folder), then run `systemctl --user daemon-reload` and `systemctl --user restart my-app-ondemand.socket`.

Every app renders the same template, so update the apps on one host together.

`PodmanRenderedPreset` has a new `systemdDropIns` list and `systemdTemplates()` method, and `systemdUnitsOfType()` leaves templates out. If you install rendered presets yourself, copy the drop-in folders too, and don't enable the templates.

## From 6.2 to 6.3

Nothing breaks: generated files, published presets and published configs keep working.

- `proxy_prefix` is deprecated. The proxy's name is now the `proxy` substitution, so move a custom value there when you get to it. A `proxy_prefix` in a published config is still read until you do:

    ```php
    'substitutions' => [
        'proxy' => env('PODMAN_PROXY_PREFIX', 'proxy'),
    ],
    ```

- `PodmanConfig::proxy()` is deprecated. Read `{{proxy}}` from `PodmanSubstitutions::all()` instead.

New in 6.3: built-in host and upstream placeholders (`{{viteHost}}`, `{{viteUpstream}}`, ...), which the `proxy` preset now uses, `container_prefix`, `PodmanCaddyRoutes`, and friendlier `substitutions`. See [Placeholders](docs/customizing.md).

## From 6.0 to 6.1

The idle check comes with the on-demand socket now, on every host. Installing `my-app-ondemand.socket` also installs `my-app-idle.timer` and `my-app-idle.service`, and the socket starts the timer. `lpod idle enable` isn't needed anymore: [`lpod`](docs/lpod.md) v3.0.0 drops its own `lpod-idle@` check. See [The idle check](docs/ondemand.md#the-idle-check).

1. If you published `config/podman.php`, add `idle_workers` to its `ondemand` block. If your app only runs Horizon, set it to `horizon`:

    ```php
    'idle_workers' => env('PODMAN_ONDEMAND_IDLE_WORKERS', 'queue,horizon'),
    ```

2. If you listed extra workers in `LPOD_IDLE_WORKERS`, or added them to a published `systemd/idle.service`, add them to `PODMAN_ONDEMAND_IDLE_WORKERS` instead. Update or remove a published `ondemand` preset.

3. Regenerate the preset, turn off the old check, and reinstall the socket:

    ```bash
    php artisan podman:generate ondemand
    lpod self-update                             # to v3.0.0 or later
    lpod idle disable my-app                     # turns off lpod-idle@my-app.timer
    systemctl --user disable my-app-idle.timer   # only if you enabled it by hand before
    lpod install ondemand/my-app-ondemand.socket --replace
    ```

    Without lpod, copy `my-app-ondemand.*` and `my-app-idle.*` to `~/.config/systemd/user`, then run `systemctl --user daemon-reload` and `systemctl --user restart my-app-ondemand.socket`.

## From v5 to v6

The presets name their volumes after the app, without Quadlet's `systemd-` prefix: `my-app-pgsql` instead of `systemd-my-app-pgsql`, and `proxy-data` instead of `systemd-proxy-data`. Containers and networks keep their `systemd-` names, so hosts such as `DB_HOST=systemd-my-app-pgsql` don't change.

Your data stays in the old volumes. Once you regenerate and reinstall the units, the services start with new, empty volumes, so copy the data over first:

1. Update the package:

    ```bash
    composer require foxws/laravel-podman:^6.0
    ```

2. If you published presets to `containers/stubs`, remove `systemd-` from their `VolumeName=` lines. To keep the old names instead, leave them as they are and skip step 4.

3. Stop the app and its services:

    ```bash
    systemctl --user stop 'my-app*'
    ```

4. Copy every volume to its new name:

    ```bash
    for old in $(podman volume ls --format '{{.Name}}' --filter name='^systemd-my-app-'); do
        new="${old#systemd-}"
        podman volume create "$new"
        podman volume export "$old" | podman volume import "$new" -
    done
    ```

    Do the same for `systemd-proxy-` if you use the `proxy` preset.

5. Regenerate and reinstall the units, then start the app:

    ```bash
    php artisan podman:setup
    lpod install production/app.quadlets --replace
    # ...and every other service you use
    lpod my-app up
    ```

6. Once everything works, remove the old volumes with `podman volume rm`.

## From 5.2 to 5.3

The devcontainer configs now mount only `~/.ssh` by default. The `ai` configs no longer mount `~/.claude`, `~/.claude.json` and `~/.codex`. They're listed as comments with the new `~/.config/gh`, `~/.aws` and `~/.config/cloud` mounts, because Podman won't start the container when one of them doesn't exist on your host.

Your `.devcontainer/devcontainer.json` doesn't change until you copy a regenerated config over it. When you do, uncomment the mounts you used before. See [Mounting host folders](docs/devcontainer.md#mounting-host-folders).

## From 5.0 to 5.1

The idle check moved into [`lpod`](docs/lpod.md) v2.2.0. The `ondemand` preset still renders `my-app-idle.timer`, for hosts without lpod (see [Without lpod](docs/ondemand.md#without-lpod)). If you use lpod, switch to its idle check:

1. Upgrade `lpod`. Version 2.1 has no `self-update` yet, so run the installer:

    ```bash
    curl -fsSL https://github.com/foxws/lpod/releases/latest/download/install.sh | bash
    ```

2. Swap the old timer for the new one:

    ```bash
    lpod remove my-app-idle.timer
    lpod idle enable my-app
    ```

3. If you added a worker to a published `idle.service`, list it in `LPOD_IDLE_WORKERS` instead. See [the idle check](docs/ondemand.md#stopping-another-worker).

## From v4 to v5

v5 lets the whole stack sleep, not just the app. Once the app is idle and no work is left, the queue workers, the scheduler timer and every service stop too: the database, cache, search, storage, Mailpit and Reverb. The next request starts them again. See [Sleeping services](docs/ondemand.md#sleeping-services).

If you use an AI agent with [Laravel Boost](https://github.com/laravel/boost), run `php artisan boost:update` after upgrading, then ask it to upgrade laravel-podman. The `podman-upgrade` skill walks it through the steps below, including your published presets.

### 1. Update the package

If you run production in these containers, install it as a regular dependency, not with `--dev`. The idle check runs `php artisan podman:idle` inside your containers, and production images are built without dev dependencies:

```bash
composer remove foxws/laravel-podman --dev
composer require foxws/laravel-podman:^5.0
```

If you only use it for development and deploy elsewhere, keep it in `require-dev`:

```bash
composer require foxws/laravel-podman:^5.0 --dev
```

If you published `config/podman.php`, copy the new `idle` block from the [package config](config/podman.php). If you set `presets` (or `PODMAN_DEFAULT_PRESETS`), add `ondemand` to it: the on-demand socket moved into this new preset.

### 2. Decide whether services should sleep

Services follow `PODMAN_ONDEMAND_ENABLED`, like the app. To keep the app and every service running all the time, set it to `false`.

With it on, keep in mind:

- Scheduled tasks only run while the app is awake. Tasks that must run on time, like nightly backups, need `PODMAN_ONDEMAND_ENABLED=false`.
- Host ports don't wake a sleeping service. A database client, or an S3 URL requested while the app sleeps, gets no answer.

### 3. Rename `frankenphp-octane` to `production`

The `frankenphp-octane` preset is now called `production`. The `development` preset runs FrankenPHP and Octane too, so the old name didn't tell them apart.

- Published it? Rename the folder: `mv containers/stubs/frankenphp-octane containers/stubs/production`.
- Replace `frankenphp-octane` with `production` in `presets` (or `PODMAN_DEFAULT_PRESETS`), in scripts and CI workflows (e.g. `podman/frankenphp-octane/runtimes/Containerfile`), and in your `lpod install` commands.
- The unit names don't change, so installed services keep running. Reinstall them from `production/` in step 5, and remove the old output with `rm -r podman/frankenphp-octane`.

### 4. Update published presets

Skip this step if you haven't published any presets. Otherwise, make these changes to each published `development` or `production` preset. Compare with the new files in `vendor/foxws/laravel-podman/stubs/{preset}`.

- **Services** (`pgsql`, `mysql`, `mariadb`, `mongodb`, `valkey`, `redis`, `memcached`, `rustfs`, `meilisearch`, `typesense`, `mailpit`, `reverb`): add `StopWhenUnneeded={{ondemand}}` under `[Unit]`. For `typesense`, `mailpit` and `reverb`, it replaces `PartOf={{application}}.container`.
- **Health checks:** add the vendor's `Notify=healthy` and `Health*=` block under `[Container]` to `pgsql`, `mysql`, `mariadb`, `mongodb`, `valkey`, `redis`, `rustfs`, `meilisearch`, `typesense` and `mailpit`, so the app waits until they accept connections.
- **`quadlets/app.quadlets`:** a service with `StopWhenUnneeded=` that nothing needs stops right after it starts. Add every service you use besides the database and cache to `Wants=`, e.g. `{{application}}-rustfs.container`. In `production`, also add the queue worker (or Horizon) and `{{application}}-schedule.timer`, so they wake with the app.
- **Queue workers that keep running** (always in `production`, or a `development` worker you took out of `PartOf=`): add the services their jobs use to a `Wants=` line under `[Unit]`, e.g. `rustfs` for uploads or `mailpit` for queued mail. Otherwise those services sleep with the app mid-job.
- **`systemd/`:** delete `ondemand.socket` and `ondemand.service`. They live in the `ondemand` preset now. `production` keeps `schedule.timer`.

### 5. Regenerate and reinstall

```bash
php artisan podman:setup
lpod install ondemand/my-app-ondemand.socket --replace
lpod idle enable my-app
```

- `lpod idle enable` needs `lpod` v2.2.0 or later. Upgrade it by running its installer again: `curl -fsSL https://github.com/foxws/lpod/releases/latest/download/install.sh | bash`.
- The socket keeps its unit name, so installing it from its new path replaces the old one.
- Reinstall every service you use with `--replace`, so they pick up `StopWhenUnneeded=` and their health check, e.g. `lpod install development/pgsql.quadlets --replace`.

### 6. Check it

Let the app idle for `PODMAN_ONDEMAND_IDLE_TIMEOUT` (set it to `1min` to try it), then check that everything stopped:

```bash
systemctl --user list-units 'my-app*'
lpod my-app open   # wakes the app and its services again
```

## From v3 to v4

v4 makes [on-demand services](docs/ondemand.md) the default. The app starts on its first request and stops after 10 minutes without traffic. A systemd socket listens on port `8000`, and the app itself is published on `127.0.0.1:18000`.

Using an AI agent with [Laravel Boost](https://github.com/laravel/boost)? Run `php artisan boost:update` after upgrading, then ask it to upgrade laravel-podman. The `podman-upgrade` skill walks it through the steps below, including your published presets.

Using the package's classes directly? The `Podman` facade and class are removed, and the config readers (`prefix()`, `uid()`, `s3Buckets()`, the on-demand settings, ...) moved from `PodmanQuadletPath` to a new `PodmanConfig`.

### 1. Update the package

```bash
composer require foxws/laravel-podman:^4.0 --dev
```

If you published `config/podman.php`, copy the new `ondemand` block from the [package config](config/podman.php). Without it, the defaults apply.

### 2. Decide whether to keep the app running

On-demand is on by default. To keep the app running all the time, as in v3, add this to `.env` and skip the socket in step 5:

```ini
PODMAN_ONDEMAND_ENABLED=false
```

Running several apps on one host? Give each its own `PODMAN_ONDEMAND_LISTEN` and `PODMAN_ONDEMAND_PORT`.

### 3. Check your database and cache versions

Database and cache images are now pinned to a major version instead of `latest`:

| Service | Image |
| --- | --- |
| `pgsql` | `postgres:18` |
| `mysql` | `mysql:26` |
| `mariadb` | `mariadb:13` |
| `mongodb` | `mongo:8` |
| `valkey` | `valkey:9` |
| `redis` | `redis:8` |
| `memcached` | `memcached:1.6` |
| `meilisearch` | `meilisearch:v1.54` |
| `proxy` | `caddy:2` |

These match what `latest` pointed to when v4 was released. If your services were auto-updated, you're already on them. If not, check first, e.g. `lpod my-app-pgsql run postgres --version`. A database can't open data written by a newer major, and moving to a newer major may need a migration (for example `pg_upgrade` for Postgres). If you're on another major, publish the preset and set the image tag you run.

### 4. Update published presets

Skip this step if you haven't published any presets (nothing in `containers/stubs/`, or whatever `stubs_path` is). Otherwise, make these changes to each published `development` or `frankenphp-octane` preset. Compare with the new files in `vendor/foxws/laravel-podman/stubs/{preset}`.

- **`quadlets/app.quadlets`:**
  - Add `StopWhenUnneeded={{ondemand}}` under `[Unit]`.
  - Under `[Container]`, add `PublishPort=127.0.0.1:{{ondemandPort}}:8000`. Remove any `PublishPort=8000:8000`, because the socket uses that port now.
  - Under `[Container]`, add the health check, and remove any existing `HealthInterval=`/`HealthTimeout=`/`HealthRetries=` lines:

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

  - Under `[Build]`, replace `Environment=UID={{appUid}}` and `Environment=GID={{appGid}}` with `BuildArg=UID={{appUid}}` and `BuildArg=GID={{appGid}}`. `Environment=` never reached the Containerfile, so the image's user was always built as 1000.
- **Every other `quadlets/*.quadlets`:** replace `BindsTo={{application}}.container` with `PartOf={{application}}.container`.
- **`development` sidecars** (`queue`, `horizon`, `schedule`, `reverb`, `vite`): add `HealthCmd=none` under `[Container]`. They don't run FrankenPHP's web server, so its built-in health check always fails.
- **Database and cache quadlets:** pin the image tags, as in step 3.
- **`runtimes/Containerfile`:** replace `FROM docker.io/dunglas/frankenphp:latest` with `ARG FRANKENPHP_VERSION=1-php8.5` followed by `FROM docker.io/dunglas/frankenphp:${FRANKENPHP_VERSION}`. You can also drop the final "Clean up unnecessary files" layer. Keep the build-time `key:generate` in `frankenphp-octane`: the frontend build can boot Laravel (Wayfinder does), which needs a key.
- **`systemd/`:** copy the folder from the package preset. It holds `ondemand.socket` and `ondemand.service`, plus `schedule.timer` for `frankenphp-octane`.
- **`frankenphp-octane` only:**
  - **`queue.quadlets` / `horizon.quadlets`:**
    - Drop the app from `After=`.
    - Use `Requires=`/`After=` on the database and cache instead.
    - Add `[Install]` `WantedBy=default.target`.
  - **`schedule.quadlets`:**
    - Run `artisan schedule:run` instead of `schedule:work`.
    - Depend on the database and cache instead of the app.
    - Add `Environment=APP_OPTIMIZE=false` under `[Container]`.
    - Replace the `[Service]` section with `Type=oneshot`, `TimeoutStartSec=300` and `TimeoutStopSec=60`.
  - **`runtimes/entrypoint.sh`:** copy the new `chown` loop and the `APP_OPTIMIZE` check from the package. Without them, the scheduler would `chown -R` your volumes and run `optimize` every minute.
  - **`app.quadlets`:** remove the queue worker (or Horizon) and the scheduler from `Wants=`.

### 5. Regenerate and reinstall

`podman:generate` now removes a preset's previous output (`podman/{preset}/`) before rendering, so don't keep hand edits there.

Stop the app first, so its old port is free:

```bash
lpod my-app down
php artisan podman:setup
lpod install development/app.quadlets --replace
lpod install development/my-app-ondemand.socket --replace   # skip when PODMAN_ONDEMAND_ENABLED=false
lpod install proxy/proxy.quadlets --replace
```

Rebuild the app image once, so it picks up the base image tag and the `UID`/`GID` build args:

```bash
lpod my-app-build restart
```

Also reinstall every other service you use with `--replace`: the sidecars (`queue`, `horizon`, `schedule`, `vite`, `reverb`, `inertia-ssr`, ...) pick up `PartOf=`, and the database and cache services pick up their pinned image.

For `frankenphp-octane`, also install the scheduler timer, and start the queue worker (or Horizon), which now runs on its own:

```bash
lpod install frankenphp-octane/my-app-schedule.timer --replace
lpod my-app-queue up   # or my-app-horizon
```

Installing sockets and timers needs the latest [`lpod`](https://github.com/foxws/lpod) (added in [foxws/lpod#11](https://github.com/foxws/lpod/pull/11)). Update it with the install command in the [`lpod` docs](docs/lpod.md#installation).

On a server, run `loginctl enable-linger` once, so the socket listens after a reboot without a login.

### 6. Check it

```bash
lpod my-app open
```

The first request starts the app. It needs a working `GET /up` route, which Laravel 11+ apps have by default. Without it, the app never counts as started.

Other behaviour changes:

- `lpod my-app up` no longer keeps the app running. Nothing needs it, so systemd stops it again. Send a request instead.
- `lpod my-app artisan ...` only works while the app is awake.
