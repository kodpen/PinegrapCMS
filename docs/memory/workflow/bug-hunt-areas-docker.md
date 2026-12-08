---
name: bug-hunt-areas-docker
description: Bug hunt of the Docker setup (2026-12-08, #14272): three fixes (API path in nginx, a checkout's local files in the images, log size), what read clean, what is left
---

## Which area was it?
- "Docker setup" of 2026.11.0: everything in `docker/` (Dockerfile, its ignore file, compose file, `install.sh`, `cron.sh`, `job-ready.php`, `nginx.conf`, `php-settings.conf`), `includes/install_cli.php`, `tools/check_docker.sh`, `tests/docker_nginx_test.php` and `.github/workflows/docker-publish.yml`. PR #14272.
- The stack was built and started in the cloud sandbox (dockerd starts there; the build needs the proxy CA and cannot fetch imagick from GitHub, so a local copy of the Dockerfile without imagick was used).

## What was fixed?
- `integration.php/products` and `oauth.php/token` answered the site's 404 page: `location ~ \.php$` did not take an address with a path after the script, so the router got it. Now `\.php(/|$)` with `fastcgi_split_path_info` and PATH_INFO kept before `try_files` (platform/docker.md).
- A checkout's `.env`, `config.local.php`, `*.ini`, `*.log` and `_probe_/_seed_/_dev_*.php` next to the software went into both images (a `.php` one runnable over HTTP): the ignore file only covered `pinegrap/data/`.
- The app (php-fpm) and web (nginx) containers log every request with no size limit; only cron had one. Both now keep 3 × 10 MB.

## What was read and found clean?
- The deny rules come before PHP and static files (`data/`, `includes/`, dumps, `.env`, `.git`); a `.php` under them with a path after it is refused too.
- The install service (idle without an administrator, `skipped:` on the next start, no password in its log), the cron gate on the database version, a recreated app container, the volume filled once from the image, the publish workflow (no secret, fork runs do not push).

## What is left?
- PHP sessions live in the app container's `/tmp`: recreating it (each update) signs everybody out. Not changed.
- php-fpm keeps the image default of 5 workers; slow requests can queue a busy site. Tuning, not changed.
- `mail()` has no mail server in the container (busybox sendmail); a site needs its SMTP settings.
- MariaDB prints its random root password in `docker compose logs db` (the image's behaviour; the database is not published).
