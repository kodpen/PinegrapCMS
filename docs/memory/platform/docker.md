---
name: docker
description: docker/ compose stack (PR #565): app (PHP-FPM 8.3), web (nginx), MariaDB 10.11, cron gated on the database version, one-shot install service, data volume, nginx rules in step, CI check
---

## What is in docker/?
- `Dockerfile`, two targets built from the repository root: `app` (php:8.3-fpm-alpine plus mysqli, pdo_mysql, gd with JPEG/PNG/WebP/AVIF, imagick, zip, intl, exif, opcache, ftp; `docker/php-settings.conf`, named .conf as `.gitignore` drops `*.ini`) and `web` (nginx:stable-alpine with `docker/nginx.conf` and a copy of the same files for static assets).
- `docker-compose.yml`: app and web log every request and keep 3 × 10 MB of log, cron 3 × 1 MB (#14272; without a limit the json-file log filled the disk). `db` (mariadb:10.11, not published), `app`, `cron` (app image, `pinegrap-cron`), `install` (app image, `docker/install.sh` as www-data, after `app`; the unattended install, platform/install-command-line.md; every `PG_INSTALL_*` variable of the help but the path and the web server is passed through), `web` on `PG_HTTP_PORT` (8080). Volumes `data` (`pinegrap/data/`: config.php, uploads, layouts, backups) and `db`.
- The folder ships in the release tree (release-status.md).
- README "Try it with Docker" (EN, TR) repeats the compose header's commands, variables, URLs, volumes.

## Why is imagick not from PECL?
- pecl.php.net's 504s (2026-10-21) broke every build: `IMAGICK_VERSION` tag is fetched from GitHub, `@PACKAGE_VERSION@` filled in (#1080).

## What does the image take from the repository?
- Only the root `index.php` and `pinegrap/`; `web.config` and `download_assistant.php` stay out. `Dockerfile.dockerignore` (BuildKit) is an allow-list: `index.php`, `pinegrap/`, the copied docker/ files, and of `pinegrap/data/` only the tracked files (guards, `config(default).php`, `cacert.pem`, the two starter sites), so a development machine's real config.php, uploads and backups never reach an image layer. `data/config.php` starts as `<?php ?>`.
- It also drops what `.gitignore` keeps on one machine anywhere in the tree: `.env`, `config.local.php`, `*.ini`, `*.log`, `*.skill`, `pinegrap/_seed_/_probe_/_dev_*.php`; before #14272 both images took them.
- A new named volume is filled from the image on first start (starter sites included). Later images do not refresh the volume.

## How do nginx and the installer's rules stay the same?
- The rules between the markers in `docker/nginx.conf` are `pg_server_config_default('nginx')` for a site at `/` in `pinegrap`; `tests/docker_nginx_test.php` fails when a directive is missing or out of order, and checks the deny rules come before the PHP location. The static location (gzip, expires) follows them.
- `location ~ \.php(/|$)` falls back to `/pinegrap/router.php` for a missing script, as Apache and IIS do. It splits `integration.php/products` and `oauth.php/token` with `fastcgi_split_path_info` and passes PATH_INFO, kept in `$pinegrap_path_info` before `try_files` (which clears it). Before #14272 (`\.php$`) every API and OAuth call got the site's 404 page. `fastcgi_pass` takes a variable with `resolver 127.0.0.11`: a fixed `app:9000` kept a stale address (502).

## When does the cron service run job.php?
- Every `PG_CRON_INTERVAL` seconds (60), one run at a time, only while `pinegrap-job-ready` (`docker/job-ready.php`) says the database `config.version` equals the last version of `versions.php`. The installer writes config.php before it runs the upgrade steps; a job started then would work on half-built tables. A database behind or ahead of the code waits too.

## What about updates?
- The software is in the image: a release is installed by pulling (docker-image-publishing.md) or building the new image and recreating the containers. A panel update lasts only until the app container is recreated (web keeps the old static files; the code is then older than the database and cron waits). The owner left it so: docker-decisions.md.

## How is it checked?
- `tools/check_docker.sh` in CI, and by hand in the sandbox: docker-check.md.

Related: docs/memory/platform/server-config-web-root-rules.md, docs/memory/platform/docker-check.md
