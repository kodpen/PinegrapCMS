---
name: install-new-path-hunt
description: Bug hunt of the installer's new path (2026-12-11): the URL scheme a baseline site lacked, what was installed through the screen and read clean, what was left for a decision
module: install_first_day
---

## What was broken, and what fixed it?
- A site installed with a template or "later" had `config.url_scheme` NULL: the baseline blanks it as run state and the installer wrote only `hostname` and `path`. Every redirect then sent `127.0.0.1:8000/pinegrap/index.php…` without "http://", which the browser read as a relative address: the panel's sign-in answered "Not Found".
- Fix: the installer writes `url_scheme = pg_install_url_scheme(<stored>)` in the same UPDATE as the host name: the stored value when it is "http://" or "https://", else "http://", as `english_default` ships. A classic site and a backup keep theirs. Test: `test_install_url_scheme` in `tests/install_first_day_test.php`.

## What was installed through the screen?
- Sandbox, 1,440 and 390 px: Turkish, English and German, each with a template (Bakery, Podcast Network), "later" and the classic site; the command line with `PG_INSTALL_STARTER=turkish_default`. No PHP warning in the pages, no console error but the tile previews' own "Blocked script execution" (their iframes run no script).
- After each: the config row, pages, tax zones, currencies, shipping methods, country, arrival dates, folders, files and the "Order Shipped" profile read from the database.

## What read clean?
- Words and region in all three languages (German takes the default region with German names where keys exist); the 20 % rate; the "being set up" 503 of a "later" site and its "Choose your design" step; 13 sample pictures (no posters without Imagick); the template's 62–66 pages with no starter page; the long site name (100 characters) on the summary and result at 390 px; the old starter name's note.

## What was left?
- A Turkish classic site, and `turkish_default` on the command line, install `english_default` with owed language `en`, so the pre-information form and distance sales contract stay off (they were on with `turkish_default`). A decision, issue #14993.
- German sites take English for words with no German key (the "Order Shipped" e-mail, "Sample pictures"): translation gaps, not installer faults.

Related: docs/memory/platform/install-baseline-build.md, docs/memory/platform/install-baseline-path.md
