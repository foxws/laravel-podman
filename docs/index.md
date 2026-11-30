---
title: Introduction
metadata:
  role: Containers
  group: deploy
  eyebrow: "Containers · Podman Quadlet · Pods"
  desc: "The parts of running a Laravel app in Podman containers that must live in the app: an idle check, and Caddy helpers."
  requires: "PHP ^8.5"
  laravel: "13.x"
  runtime: "Podman (Quadlet)"
  licence: MIT
---

# Introduction

This package holds the parts of running a Laravel app in [Podman Quadlet](https://docs.podman.io/en/latest/markdown/podman-systemd.unit.5.html) containers that must live in the app itself:

- **[`php artisan podman:idle`](commands.md#podmanidle)** tells whether the app still has work in progress: queued, running or delayed jobs, Horizon's supervisors, the database, and Scout. [Pods](https://github.com/foxws/pods) runs it as the idle command of suspend, which pauses the queue worker or Horizon while nobody visits the app.
- **[Caddy helpers](caddy.md)** let the app's own FrankenPHP Caddy serve Reverb, Mailpit and S3 under the app's hostnames, or under paths of its domain.
- **[A starting page for a paused Vite](vite.md)** shows a page that reloads itself, instead of an error, while Pods' suspend starts the Vite dev server again in development.

Your app's Quadlets live in its own repository, as plain files, like a `docker-compose.yml`. [Pods](https://github.com/foxws/pods) installs them from Git and manages them on one or more hosts. Up to 7.x, this package rendered them from presets; see [UPGRADING.md](https://github.com/foxws/laravel-podman/blob/main/UPGRADING.md) for moving on.

## Requirements

- PHP 8.5 and Laravel 13.

## Installation

```bash
composer require foxws/laravel-podman
```

Install it as a regular dependency, not with `--dev`: Pods runs `podman:idle` inside your production containers, which are built without dev dependencies.

To change the checks, publish the config:

```bash
php artisan vendor:publish --tag="podman-config"
```

## Using it with Pods

Add a `suspend` block to your app's `pods.yml`, with the queue worker or Horizon as the containers to pause and `podman:idle` as the idle command:

```yaml
suspend:
    containers: [my-app-queue]
    after: 15min
    idle_command:
        container: my-app-queue
        command: php -d variables_order=EGPCS /app/artisan podman:idle
```

## Links

- [CHANGELOG](https://github.com/foxws/laravel-podman/blob/main/CHANGELOG.md)
- [foxws/pods](https://github.com/foxws/pods)
- [Podman Quadlet reference](https://docs.podman.io/en/latest/markdown/podman-systemd.unit.5.html)
