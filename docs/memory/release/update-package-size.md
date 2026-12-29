---
name: update-package-size
description: The update package's size (#21109): it stays as the vendor's tool builds it, what a 2026.4.10 site with 128M of memory does with it, which sources the software reads, figures of a smaller package
---

## Is anything left out to make the update package smaller?
- No. Owner (2026-12-25): nothing changes in the package. No file is cut, `build_packages.php` stays, and no step of ours repacks its result. The workflow only reports the size ([[release-packages]]).

## What does a 2026.4.10 site do with a large package?
- Its updater holds the whole package in memory. At `memory_limit` 128M, 68.4 MB ended with "Allowed memory size exhausted" in 20 of 150 PHP starts (2026-12-25). The screen stays at 40 %, "Downloading...", with no message; the site is whole, and pressing Update again after a reload worked. 256M is enough.
- 300 downloads each on PHP 8.3 and 7.4: 64.13 MB broke none, 68.43 MB broke 23 and 11.
- It ends the download after 120 seconds: 68.4 MB need about 4.6 Mbit/s.
- The way out is the upload by hand (FTP, then `pinegrap/install/`) or the download assistant (not when the files were cut: `update-cut-old-updater.md`). 2026.11.0's own updater writes to disk (2 MB peak).

## What would a smaller package have to keep?
- The designer's sources (`assets/js/style_designer*.js`): `pg_designer_i18n_keys()` collects the translation keys from them on every site, `_pg_designer_block_css_source()` the block styles. `assets/js/pg_fx.src.js`: `pg_cleanup_design_lists()`.
- Files directly in `pinegrap/` and under `includes/`: the integrity check would call them missing.
- With those kept, the other sources and the source maps out and 7-Zip's deflate, 68.09 MB became 62.35 MB. The languages de, fr and es are 9.2 MB of it.
