<?php

use Foxws\Podman\Support\Idle\Checks\DatabaseCheck;
use Foxws\Podman\Support\Idle\Checks\QueueCheck;
use Foxws\Podman\Support\Idle\Checks\ScoutCheck;

return [
    /*
    |--------------------------------------------------------------------------
    | Idle Checks
    |--------------------------------------------------------------------------
    |
    | "podman:idle" exits 0 once the app has no work in progress, so it can
    | serve as the idle command of Pods' suspend ("suspend.idle_command" in
    | pods.yml), which pauses the queue workers while the app is quiet. It
    | runs every check below for something the app uses, going by its
    | config (QUEUE_CONNECTION, DB_CONNECTION, SCOUT_DRIVER). Add or remove
    | checks here.
    | To configure a check, register the checks from a service provider
    | with "app(PodmanIdle::class)->checks([...])", which replaces this list.
    |
    */

    'idle' => [
        'checks' => [
            QueueCheck::class,
            DatabaseCheck::class,
            ScoutCheck::class,
        ],
    ],
];
