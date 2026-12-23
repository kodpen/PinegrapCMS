---
name: docker-check
description: How the Docker stack is checked: tools/check_docker.sh in CI (docker-check.yml) and how to build and run it in the cloud sandbox
---

## What does tools/check_docker.sh check?
- When: CI `.github/workflows/docker-check.yml`, every push to development (unless its merge train ran it on that commit, `ci-landing-checked.md`) and pull requests that touch docker/ or the files the images depend on.
- The build: a file planted in `pinegrap/data/files/` and a checkout's machine files (`.env`, `config.local.php`, `*.ini`, `*.log`, `_probe_*.php`) must not reach the images; the app, web and cron logs have a size limit; extensions and settings.
- The web server: 403 for data/, includes/ and dumps, a static file, an uploaded picture over nginx, `integration.php/products` answering the API's JSON.
- The site: the install service (idle without an administrator, installs the starter site with one, `skipped:` the next time), home page, control panel, a recreated app container, a job.php run from the cron container.
- In the cloud sandbox `dockerd` can be started by hand. Inside a build the network needs the proxy CA and `https_proxy`, and GitHub's imagick archive is refused (403): build a scratch copy of the Dockerfile that adds the CA and leaves imagick out, run the check against those images, and let CI prove the real Dockerfile.

Related: docs/memory/platform/docker.md
