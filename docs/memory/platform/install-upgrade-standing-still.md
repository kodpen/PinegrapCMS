---
name: install-upgrade-standing-still
description: The upgrade screen's notice while one database statement has run for minutes - full disk, maybe a full disk, or only slow; how it is asked without waiting on a table (#23588)
module: install_first_day
---

## What did it look like before?
- The database server waited for space at 0 MB free and the screen went on with "The upgrade is running" without a cause (#23588).

## What does the screen say, and when?
- Only once the statement at work has run for `PG_INSTALL_WATCH_SECONDS` (180): "The disk of the server is full" when a disk with less than `PG_INSTALL_WATCH_ROOM` (10 MB) was read, "This step takes long; the disk of the server may be full" when the database's disk cannot be read, "This step takes long" when it has room.
- The first two say the way out: make room, open the page again, "Follow the upgrade". The notices stand above the bar (`pg_install_ui_watch()` in `includes/install/states.php`).
- It is a notice only: nothing is stopped, refused or started by it. It goes with the next answer of the run or once the statement is over.

## How is "standing still" known?
- The holder of the upgrade lock (`IS_USED_LOCK()`) and its `Time` in `SHOW PROCESSLIST`: every short statement starts it again, so an update that moves never shows it, whoever runs it (this tab, another one, cron).
- Progress files say nothing here: one version is one request.
- A list that hides the holder (another database user, a server without `GET_LOCK`) gives no notice.

## Why its own endpoint before the language is read?
- `install_action=upgrade_watch` in `install/index.php` stands beside `progress`, before the first query on `config`: the step may hold any table locked. It reads no table and writes neither a file nor the session (`pg_session_install_read()`), see `includes/install/upgrade_watch.php`.
- The answer is one word (`full`, `maybe`, `slow` or empty), never a path or a size. Only a session that was shown the upgrade screen may ask (a mark in the session, a day long, with the form's token); every other gets 403.

## Which disks are read?
- The site's `data/` folder; with the server on this machine (`DB_HOST`) also `datadir`, `tmpdir` and the binary log's folder. Room on the site's disk alone says nothing of the database's: `maybe`.
- A hosting quota is not seen by `disk_free_space()`: "This step takes long" says that the server's disk has room and that the account's own limit is to be looked at in the hosting panel.

## What does MariaDB 10.11 do on a full disk?
- A MyISAM write waits ("Waiting for someone to free space") and tries again every 60 s; an InnoDB `CREATE` answers with an error; an InnoDB file that cannot grow can end the server. (confirmed 1, 2026-12-29)

## How is it tried?
- A second MariaDB on a small ext4 image, filled to 1 MB while the step runs; for the other states `LOCK TABLES orders WRITE`, and `-d disable_functions=disk_free_space`.

Related: docs/memory/platform/install-upgrade-run-states.md, docs/memory/platform/disk-full-restore-trial.md
