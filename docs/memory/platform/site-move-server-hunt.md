---
name: site-move-server-hunt
description: Bug hunt of a whole site moved to another server, path and address (2026-12-28): how it is tried on one machine, what was fixed, what read clean, what was left and not tried
---

## How is a move tried on one machine?
- Server A and server B are two worktrees with their own IP of 127.0.0.0/8, a name in `/etc/hosts`, database and `data/config.php`; B has another PHP version and an empty `data/config.php`.
- MySQL 8.0 beside MariaDB: `apt-get download` of `mysql-server-core-8.0`, unpacked with `dpkg -x`, started with its own data directory, port and `--secure-file-priv=`.
- https: a small TLS front that sends `X-Forwarded-Proto`, its address under Trusted Proxies.
- The backup made on A is laid in B's backups folder and restored by B's installer.

## What was fixed?
- A Secure Mode backup on a server opened over http locked its owner out: `restore-keeps-site-state.md`.
- The lines after a move left out blog posts, form, receipt and event texts, applications, calendar subscriptions and product feeds; note pictures stayed on the old server; back home the save said the passkeys were lost: `site-moved-address-hunt.md`.
- Without the old key an authenticator app's right code was refused with "check the time on your phone": `restore-site-key.md`.

## What read clean?
- A (PHP 8.6, MariaDB 10.11, https) to B (PHP 8.3, MySQL 8.0.46): root, a folder, http, https, www; with and without the key.
- Site links, canonical, short link patterns, robots.txt; 75 panel screens in a folder; the scheduled task; a purchase (the next order number follows); Secure Mode turned on from the panel later; the Hostname set back.

## What was left?
- A restore under the same Hostname says nothing of the old server that is still up: the warning is for another address only (`site-copy-warning.md`).

## What was not tried?
- A real domain, certificate or outside account; browsers' passkeys and push; calls; an update between two versions as part of the move.

Related: docs/memory/platform/site-moved-address-hunt.md, docs/memory/platform/test-copy-what-goes-out.md, docs/memory/platform/restore-site-key.md
