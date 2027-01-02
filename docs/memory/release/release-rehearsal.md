---
name: release-rehearsal
description: Rehearsal of a release with its two built packages (2026.11.0, #23495): install and update from the ZIPs; how to run it again, found, not tried
---

## What does the rehearsal try that a test from the source tree does not?
- What a customer gets: the two ZIPs of `.github/release/build_packages.php`, unpacked in an empty folder of a real Apache with files owned by the web server's user.

## How is it run again on the release branch?
- Tree: `git clone --bare`, then a commit without `CLAUDE.md`, `.claude/`, `docs/`, `tools/`, `tests/` and a local tag; the tool builds both ZIPs in 20 seconds. Nothing is pushed.
- Servers: two images of `php:<version>-apache` (7.1 and the newest) with `mysqli`, `mbstring`, `gd`, `zip`, `curl`; `mysql:5.7`, `mysql:8.4` and `mariadb:10.3`; all on a Docker network made with `--internal`. Mail goes to a catcher on the network's gateway.
- Updater of the old version: a small TLS server on the gateway plays `www.kodpen.com` (`/api2` answers `{"version": "2026.11.0"}`, `/pinegrap_software_update.zip` the package), its own certificate authority added to the containers' store.
- A browser walks: the installer in two languages with a design, 40 public pages, a whole order, 40 panel screens (switch ERP and Workspace on first), Page Design Studio up to Publish. Every 404, console line, `data/temp/php_errors.log` and the PHP log are read.
- Before the update: `md5sum` of every file and a dump. After it: files that changed and are not in the package, `information_schema` against the new install, `config.version` set back and the steps run again between two dumps.

## What was found in 2026.11.0 (2026-12-29)?
- Fixed: without PHP's `intl` a Turkish site's order read "Turkey" (`commerce/country-names-display.md`).
- Schema after the update equals the new install line for line (504 tables then, 505 on 2 January) on MySQL 5.7, 8.4 and MariaDB 10.3; the steps took 7 to 11 seconds; a second run changed the page cache's counter and the time of the last update check, nothing else.
- Uploads, a changed theme file, own files in `data/` and the root, `.htaccess` and `config.php` stayed. `pi.php` is deleted by the update; 1,343 old files stay as the update never deletes them.
- Of those, the old screens still answer a signed-in user with their old code (`page_designer.php` ends in a 500) until the Cleanup tool runs; its list covers all of them but `includes/local/tr.json`, which is never read beside the folder `tr/`.
- A visitor gets 403, a redirect to sign-in, an empty page or a 500 from them.
- The package carries `README.de.md` (the other two READMEs are left out) and `assets/images/Thumbs.db`: harmless.
- At `memory_limit` 128M the old updater failed at its first try and passed at the second. Its download alone, 100 PHP starts each on 7.1 and 8.6, ran out 14 and 9 times at 74.6 MB (`update-package-size.md`).
- Closing the browser after the files were replaced is safe: every address then shows the upgrade screen.
- Without `mbstring` the installer answered a bare 500, as 2026.4.10 did; it now names what the server lacks (`platform/install-server-needs.md`).

## Which traps does the rehearsal have?
- The first visit to the panel is covered by the interface tour, the Studio opens a page read-only while another session of the same user has it open, and the starter's Office Chair needs a colour chosen. The Turkish starter ships to Türkiye alone.
- jQuery, Bootstrap and other libraries come from outside addresses; serve them from local copies or the page's scripts fail.

## What was not tried?
- IIS, a real mail server or payment gateway, the integrity check against GitHub's tag (compared by hand: no file missing or changed).
- A large shop and a full disk: `release-rehearsal-large-shop.md`. nginx, PHP-FPM and a subfolder, from the source tree: `platform/site-on-nginx-fpm-hunt.md`.

Related: docs/memory/release/release-rehearsal-again.md, docs/memory/release/release-packages.md, docs/memory/release/upgrade-test-from-tag.md, docs/memory/release/update-package-size.md
