---
section: Getting Started
order: 1
---

# Command Reference

## `podman:idle`

Exits successfully when the app has no work in progress, and fails otherwise, printing why on its first line. It is the idle command of [Pods](https://github.com/foxws/pods)' suspend, which pauses the queue worker or Horizon while nobody visits the app. Pods runs it in that container before pausing, and keeps the workers running while it fails. In the app's `pods.yml`:

```yaml
suspend:
    containers: [my-app-queue]
    after: 15min
    idle_command:
        container: my-app-queue
        command: php -d variables_order=EGPCS /app/artisan podman:idle
```

```bash
# Every check for something the app uses (queue, database, scout)
php artisan podman:idle

# Only these checks
php artisan podman:idle --services=queue,database
```

### What counts as work in progress

`podman:idle` decides whether the app is busy. It runs a check for each thing your app uses, based on its config:

| Check | Runs when | Busy while |
| --- | --- | --- |
| `queue` | `QUEUE_CONNECTION` isn't `sync` or `null` | Jobs are waiting, running or delayed, on the default queue or any Horizon supervisor's queues |
| `database` | `DB_CONNECTION` is set | Another client runs a query or holds a transaction open (PostgreSQL, MySQL, MariaDB), or an operation runs on the app's MongoDB database. Idle connections, like a worker waiting for jobs, don't count |
| `scout` | `SCOUT_DRIVER` is a search engine, like `typesense` or `meilisearch` | Indexing jobs are queued, or Meilisearch is still indexing in the background, or refuses the request (e.g. a wrong key). A Meilisearch that's asleep doesn't count |

A long job keeps the workers running until it's done. Delayed jobs count too, so they run on time.

#### Running specific checks

Pass `--services` to run only some checks. An unknown name fails, so a typo keeps the workers running rather than stopping them:

```bash
php artisan podman:idle --services=queue,database
```

#### Choosing the checks

The checks are listed in `config/podman.php`. Publish the config with `php artisan vendor:publish --tag="podman-config"` to add or remove checks:

```php
'idle' => [
    'checks' => [
        QueueCheck::class,
        DatabaseCheck::class,
        ScoutCheck::class,
    ],
],
```

To change how a check works, such as which queues it watches, register the checks in a service provider's `boot()` method instead. These replace the config list, so include every check you want:

```php
use Foxws\Podman\Support\Idle\Checks\DatabaseCheck;
use Foxws\Podman\Support\Idle\Checks\QueueCheck;
use Foxws\Podman\Support\Idle\PodmanIdle;

app(PodmanIdle::class)->checks([
    QueueCheck::new()->connection('redis')->queues(['default', 'media']),
    DatabaseCheck::new(),
]);
```

#### Writing your own check

Extend `IdleCheck`, give it a `name()`, and return an `IdleResult` from `run()`. Override `isEnabled()` to skip the check when your app doesn't need it:

```php
use Foxws\Podman\Support\Idle\IdleCheck;
use Foxws\Podman\Support\Idle\IdleResult;

class ImportCheck extends IdleCheck
{
    public function name(): string
    {
        return 'imports';
    }

    public function run(): IdleResult
    {
        $running = Import::query()->whereNull('finished_at')->count();

        return $running === 0
            ? IdleResult::idle()
            : IdleResult::busy("{$running} imports running");
    }
}
```
