---
name: release-rehearsal-again
description: Second rehearsal of 2026.11.0 with the packages of 2 January 2027 (#24432): sizes, install, update from 2026.4.10, the walk on the updated site, faults found, traps of the walk, not tried
---

## What did the second rehearsal look at?
- The packages of 821a9cde: two new installs, an update from 2026.4.10 by its own updater, and on the updated site what landed after 29 December. How it is run: `release-rehearsal.md`.
- Update package 7,055 files, 76.4 MB; full package 7,410 files, 103.8 MB (6,829 / 74.6 and 7,184 / 101.9 before). The full one alone carries `docker/` and `.github/`; both carry 34 `.src` files.

## What held?
- New install on PHP 8.6 with MySQL 8.4 in Turkish and PHP 7.1 with MySQL 5.7 in English: 169 panel screens and 30 public pages each, both logs empty.
- Update on PHP 7.1 with MySQL 5.7 (90 orders, 32 form records, 181 pages of old types): files replaced in 8 seconds, schema equal to the new install line for line (505 tables), a second run of the steps changed three housekeeping values.
- On the updated site: an order with its mails, invoice, return and refund, Profit card, Profit and loss, tills; old pages moved into the Studio, 18 of them compared before and after; converted shop pages; a flow's run with its mail; a waiting change applied; an API key; a full OAuth sign-in with PKCE, refresh and MCP; all panel screens and 181 public pages in German, then English and Turkish again.

## What was found and fixed?
- Links kept as `{path}name` were called broken and held Publish back (`platform/link-resolve-js-twin.md`).
- The region pictures of a product page answered 404 (`designer/legacy-region-preview.md`).
- Publish said "live" of a change that waits for approval (`designer/content-proposals-editor-side.md`).

## What must an updated site's administrator press?
- "Web Server Rules … missing" on the dashboard's System Status, Fix: an update never writes the web-root `.htaccess`. Until then `/.well-known/` answers 403 on Apache, so an assistant's OAuth sign-in cannot start. Pressed here: four blocks added, every address right after it.

## What was seen once and not proven?
- PHP 7.1.33 with opcache: several Apache children ended with a segmentation fault right after the old updater replaced the files, one empty answer each; the next request worked, none after a restart. Probably the old version's `opcache_reset()`.

## Which traps did the walk have?
- A settings field set by a script in a folded section is put back by the guard against password managers: open the section, focus the field, type.
- A closed Studio tab keeps the page's lock for about two minutes.
- OAuth is tried with the site itself on https; an https page on a site set to http loses its cookie.

## What was not tried?
- An order and the Studio on the two new installs; the walk of the updated site on PHP 7.1; MariaDB, IIS, a real mail server or payment gateway.

Related: docs/memory/release/release-rehearsal.md
