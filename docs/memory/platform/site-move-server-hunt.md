---
name: site-move-server-hunt
description: Bug hunt of a whole site moved to another server, path and address (2026-12-28): how it is tried on one machine, what was fixed, what read clean, what was left and not tried
---

## How is a move tried on one machine?
- Server A and server B are two worktrees with their own IP of 127.0.0.0/8, a name in `/etc/hosts`, database and `data/config.php`; B has another PHP version and an empty `data/config.php`.
- MySQL 8.0 beside MariaDB: `apt-get download` of `mysql-server-core-8.0`, unpacked with `dpkg -x`, started with its own data directory, port and `--secure-file-priv=`.
- https: a small TLS front that sends `X-Forwarded-Proto`, its address under Trusted Proxies.
- The backup made on A is laid in B's backups folder and restored by B's installer.
- For the sandbox: quote every value given to curl in a script; a bare `*` becomes the folder's file names, and the request goes outside.
- The Site keeper opens with `WS_SITE_KEEPER_OPEN` and `WS_SITE_KEEPER_ALONE` true in `data/config.php`.

## What was fixed?
- A Secure Mode backup on a server opened over http locked its owner out: `restore-keeps-site-state.md`.
- The lines after a move left out blog posts, form, receipt and event texts, applications, calendar subscriptions and product feeds; note pictures stayed on the old server; back home the save said the passkeys were lost: `site-moved-address-hunt.md`.
- Without the old key an authenticator app's right code was refused with "check the time on your phone": `restore-site-key.md`.
- Without the old key: dead links in new messages, paid orders without tickets, signatures called edited, applications cut off unsaid: `restore-without-key-mends.md`.
- The call relay was left out of calls unsaid (Site Settings › Channels now names it), and an assistant on the site's own model server was said to have its key refused: it was sent none.
- The old server still running at the same address was not mentioned: `site-copy-warning.md`.
- The last screen names the scheduled task, which does not move (`pg_install_restore_scheduler_line()`).
- Scheduled jobs said that recurring products work without the Recurring payments job; it renews the store's own subscriptions.
- Assistants that scheduled flows ask run, and are paid for, on both servers: now on the warning's list. One whose key was lost ended after a day with no cause given (`ws_model_expired_text()`).

## What read clean?
- A (PHP 8.6, MariaDB 10.11, https) to B (PHP 8.3, MySQL 8.0.46): root, a folder, http, https, www; with and without the key.
- Two days late, two runs at once: a flow that waited a day made its task once; a due subscription whose card does not open was not charged and staff were told; a ticket was given for a new order.
- The Site keeper two days late, two jobs at once: the daily duty ran once and its own waiting wake once after it.
- A call live at the backup is not shown on B and ends with the next call's start (read in the code); a task and its file open; with the key a browser kept signed in stays so and a guest's cart comes back.
- Site links, canonical, short link patterns, robots.txt; 75 panel screens in a folder; the scheduled task; a purchase (the next order number follows); Secure Mode turned on from the panel later; the Hostname set back.

## What was left?
- The Site keeper's screen says "On" while its assistant's key does not open: #22897, as open PRs held the file.
- `data/config.php` does not move, so the page cache is off on B until it is turned on (Site Settings > Features). Without the key a guest's cart cookie opens no cart (`commerce/cart-comes-back.md`).

## What was not tried?
- The "files changed" check cannot be quiet on a checkout (#22866). A signed quote on its screen, the shared rows of remote copies, file store and calendars.
- A real domain, certificate or outside account; browsers' passkeys and push; an update between two versions as part of the move.

Related: docs/memory/platform/site-moved-address-hunt.md, docs/memory/platform/test-copy-what-goes-out.md, docs/memory/platform/restore-site-key.md
