---
name: update-cut-old-updater
description: An update from 2026.4.10 or older cut by a full disk or a kill: error 500 at every address; free space needed, moments tried, the way out by FTP, what the release notes lack
module: update
---

## What did the architect rule?
- Architect (2026-12-29, agent channel messages 12951 and 12964): no bug issue, the version does not wait, no question to the owner. The release notes carry the space, "do not stop the server" and the way out (`release-notes-lines-update.md`).
- Why: the fault is in the released updaters, which a new package cannot change, and there is no bridge release (`decisions-made-product-385.md`).

## What happens?
- The old updater unpacks the package straight over the live files in the package's order, without asking for free space. A stop in between leaves the new `functions.php` without its modules, or files cut in the middle: an empty 500 everywhere, `install/`, `software_repair.php` and `download_assistant.php` included.
- The database is untouched: its step comes after the files.
- Not new: the 2026.4.10 package on 2026.3.1 ends the same way (60 MB free; killed at `functions.php` and in `includes/fn/`). It needs only about 106 MB (calculated).

## How much free space does it need? (tried, 2026-12-29, package of 71 MB)
- From 2026.4.10: down with 40, 95 and 240 MB free; passes with 280 and 300. Most used at one moment: 257 MB.
- From 2026.3.1: down with 200 MB free; passes with 350. Most used at one moment: 308 MB.
- The database step adds up to six times its largest table (`columns-open-issues-step.md`), a backup made on the upgrade page its own size. After the failure the disk shows room again: the package is gone.

## At which moment does a kill lock the site out? (tried from 2026.4.10)
- Killed at `functions.php`, inside `includes/` or at `index.php`: locked out. Killed after the last file: whole, the upgrade goes on.
- From `functions.php` to the last module: 0.4 s of a 1.2 s swap here; about 15 s of 21.5 s on a disk mounted `sync` (no real slow host tried).
- A web server's limit of 5 s (nginx, PHP-FPM) did no harm.

## What is the way out? (tried after a kill, and by FTP after a full disk)
- Free up space, copy the files of `pinegrap_software_update.zip` over the site's main folder (overwrite files, merge folders), open `pinegrap/install/`, sign in as administrator, run the upgrade. All files right, schema and data as after an uncut update.
- `data/config.php`, `.htaccess` and uploaded files are not in that package and stayed as they were.

## What do the release notes' sentences say, and what do they leave out?
- They name the right zip, the copy of `config.php` and the wrong zip: `pinegrap_software.zip` empties the site's settings (tried); the saved `config.php` put back brings the site back (tried: pages and `install/` answer as before). Its `.htaccess` and `web.config` replace the site's own too.
- Open: both zips must be attached to the GitHub release of 2026.11.0; v2026.4.10 has none there.
- Left out: where to download; delete `pinegrap/pinegrap_software_update.zip` if it was left behind (75 MB).

## What was looked at and not taken?
- A warning in the `version` field of the update server's answer: the old update screen prints it, but a comparison reads it, and the server is not ours.
- `download_assistant.php` standing alone: it would need its own administrator check.
- For the next version: a plain page from `functions.php` when a module is missing (a handler for fatal errors, no file checks). It helps after a kill, not surely after a full disk, where `init.php` itself was cut.

## Does the new updater have it?
- No (tried with the updater of the beta of 2026-12-27, confirmed 1, 2026-12-29): after a kill at four moments a second Update finished. With 40 and 150 MB free it stopped before any live file was written and said that the disk is full; the site stayed as it was. How: `update-replace-window.md`.

Related: docs/memory/release/release-notes-lines-update.md, docs/memory/platform/update-replace-window.md, docs/memory/workflow/decisions-made-product-386.md
