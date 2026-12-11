---
name: install-starter-turkish-old-name
description: turkish_default left the package (IB7, PR #14979): the command line takes PG_INSTALL_STARTER=turkish_default as an old name, the tests read its dump from tests/fixtures, what still names the folder
---

## Is turkish_default still in the package?
- No. The folder `data/backups/turkish_default` is deleted from the repository (plan `install-baseline`, step IB7); the classic sample site ships in English only (`workflow/decisions-made-product-203.md`).
- A running site keeps its own `data/backups/turkish_default`: an update never touches it, and `includes/fn/backup.php` still reserves the name (`pg_backup_name_reserved()`, `pg_backup_is_starter_dump()`). `get_starter_site_folders()` in `install/index.php` still lists it, so a folder that is there is offered and installed as before.

## What does PG_INSTALL_STARTER=turkish_default do on the command line?
- Owner (2026-12-11, poll 101, `workflow/decisions-made-product-206.md`): with no such folder, `install_cli_read()` installs `english_default` with the software language `tr`; `PG_INSTALL_LANGUAGE` wins when set. The run does not fail.
- One output line before the steps, printed by `install_cli_check()` from the read's `notes`: `note: PG_INSTALL_STARTER turkish_default is an old name: english_default is installed, and its sample content is English.`
- The help text (`install_cli_variables()`) names `english_default` alone; so does the `docker/docker-compose.yml` comment.
- A `turkish_default` folder still in `data/backups` is installed as it is, with no note.
- Test: `tests/install_cli_test.php` (`test_install_cli_read_old_turkish_starter_name`, `test_install_cli_usage_names_english_default_alone`).

## Where do the tests read turkish_default now?
- From `tests/fixtures/turkish_default/` (`sql.sql`, `layouts/`, `files/scripts.js`, `files/bootstrap.css`; no pictures or videos), through `pg_test_starter_path($site, $path)` in `tests/helpers/starter_dump.php`. `english_default` is still read from `data/backups`.
- A test that needs another file of the old folder adds it to the fixture.

## What do the tools install?
- `tools/setup_sandbox.sh` posts `install_from_folder=english_default` with `default_software_language=tr`: the sandbox is the classic sample site with the panel in Turkish.
- `tools/check_docker.sh` checks only `backups/english_default/sql.sql` in the image; `docker/Dockerfile.dockerignore` no longer lets the folder in.
