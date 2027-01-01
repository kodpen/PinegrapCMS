---
name: site-user-root-runs
description: A cron line, an installation or an upgrade run by root leaves no file the web server cannot change (includes/site_user.php, #24237): who changes user, who hands over, what stays
---

## What happens when root runs cron?
- `job.php`, `email_campaign_job.php` and `update_search_index.php` go on as the owner of `data/temp`, who is the web server's user, from their start wait on (`pg_site_user_take()`), before anything is written.
- They first hand over what earlier runs of root left under `data/`. The folders are walked only when `data/temp` holds a file of root's, as every such run left one.

## What happens when root installs or upgrades from the command line?
- The run stays root, since the web root may be writable to nobody else, and hands over at its end (`pg_site_user_hand_over_site()`): the folders of `data/`, `config.php` and the server rules file.

## What stays as it is?
- A folder whose owner is not the owner of `data/temp`: the administrator's own arrangement (a folder of root's in a `data/` that is the web server's was made by such a run and is handed over). So does a site whose `data/temp` is root's.
- Without the posix extension nothing changes.
- A cron line of a third user, neither root nor the web server's: it can change nobody, and its files stay its own.

## Why?
- Measured with nginx and PHP-FPM: after one `job.php` by root a picture asked for at 640 px was not stored again and its 424 KB original was sent each time instead of 72 KB. The list of bans and the job's state files could not be renewed either. After an installation by root no layout could be saved from the panel.

Tests: `tests/site_user_test.php` (its two real runs need root, which CI is not).
Related: docs/memory/platform/site-on-nginx-fpm-hunt.md, docs/memory/platform/install-command-line.md
