---
name: release-notes-lines-update
description: Sentences the 2026.11.0 release notes must carry about the update itself: free space before it, a bar that stays at 40 %, an update that was cut, the way by hand, what to press after it
---

## How is this list used?
- Like `release-notes-lines-open.md`, which has no room for it. The wording is the architect's (2026-12-29, agent channel messages 12951 and 12964); what was tried behind it: `update-cut-old-updater.md`.

## What does an owner read before the update?
- Before you update from 2026.4.10 or an older version: have at least 350 MB of free space in your hosting account, and on top of it, when the site and its database are on one disk, six times the size of the largest of these tables: orders, order items, contacts, visits (the upgrade screen shows this second figure alone: the files are in place by then), take a fresh backup, and do not stop or restart the server while the update runs.

- Why six times (three for a table that is InnoDB already): `columns-open-issues-step.md`.

## What does an owner do when the update was cut?
- If an update was cut and the site answers with an error at every address: no data is lost. 1. Free up disk space. 2. Save a copy of pinegrap/data/config.php first. Then copy the files of pinegrap_software_update.zip over the site (FTP or the host's file manager), overwriting files and keeping the folders. Do not use pinegrap_software.zip: it empties the site's settings in pinegrap/data/config.php. 3. Open pinegrap/install/ and sign in as administrator. 4. Run the upgrade.
- This line names the zip way alone: the download assistant does not open on a locked site.

## What does an owner do when the bar stays at 40 %?
- The site is whole and still opens: reload the page and press Update again. If it stays again, go by one of the two ways by hand of `decisions-made-product-386.md`: the new `download_assistant.php` copied over the old one and opened, or steps 2 to 4 of the line above. Why the bar stays: `update-package-size.md`.

## What does an administrator do after the update?
- After the update an administrator presses Fix for "Web Server Rules" in System Status on the dashboard; until then, on Apache, an assistant cannot connect by sign-in. Why: an update never writes the web root's `.htaccess`, and the old one refuses `/.well-known/` (403).
- If a page comes up blank right after the update, reload it once. Seen once, on PHP 7.1 with opcache; the cause is not proven.

## Which switches does the Site keeper have?
- The Site keeper's three switches are constants a site may define in data/config.php: WS_SITE_KEEPER_OPEN (false: the keeper is not offered and one that was set up runs nothing), WS_SITE_KEEPER_ALONE (false: every change waits on its card), WS_KEEPER_AFTER_WEB_OPEN (false: no duty publishes after reading the web). All three are true in 2026.11.0.
