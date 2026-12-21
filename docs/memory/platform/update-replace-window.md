---
name: update-replace-window
description: What a request meets while Software Update or a beta build's update writes its files (replace step): the window's length, the three fatals it gave, the ways to close it; nothing changed yet
module: update
---

## What happens to the files during the replace step?
- `pg_panel_software_update()` step `replace` (`includes/panel/software.php`) runs `pg_extract_archive()`: a check of every entry, one `ZipArchive::extractTo()` over the live tree, then a size and CRC proof of every file. Then `pg_update_clear_opcache()`, the build file and the upgrade screen. Beta, stable and Repair Software alike.
- `extractTo()` writes entry by entry in package order (git tree order: `pinegrap/functions.php` before `includes/`, `init.php` near the end). Each file is opened with truncation and written in 8 KB pieces: never renamed into place.
- Every file of the package is rewritten, unchanged ones too. Nothing holds requests meanwhile: maintenance mode is not switched on, visitor pages, the panel, `api.php` and cron run.

## How long is the window?
- Sandbox (2026-12-21, local disk): the package of `pinegrap/` at `development`, 5,594 files, over a tree of 2026-12-06: `extractTo()` 1.3 s (2.0 s over the same build); the whole `pg_extract_archive()` 2.3 s. A shared host's disk is slower.
- Old and new files mix for the whole `extractTo()`. Old bytecode can run until the opcache reset after the proof, about 1 s more. A sampler saw `functions.php` at 8,192 of 30,626 bytes, `includes/fn/development_mode.php` new beside the old `init.php` for 0.7 s, `bootstrap.php` new while `flow_change_events.php` was not there for 27 ms.
- After it, new code runs on the old schema until the upgrade screen runs (`release/upgrade-bridge-rule.md`).

## Which reported fatals does it explain?
- "Failed opening required `includes/workspace/flow_change_events.php`" in `bootstrap.php`: from a build before 2026-12-08, `bootstrap.php` is written 83 entries before the file it requires. Reproduced.
- "Call to undefined function pg_development_mode()" in `init.php`: on a build that already has the call (7695fdd does), the update rewrites `development_mode.php`; truncated to 0 bytes it compiles without error and defines nothing. The opcache can keep that empty compile until its reset. A file over 8 KB read mid-write gives a parse error instead.
- "Failed opening required `includes/fn/clean_up_tool.php`" in `maintenance_scan_fix.php`: not by a forward update, which writes `clean_up_tool.php` 260 entries earlier (both new after 7695fdd). A rollback can: `pg_update_rollback()` deletes the added files in package order, `clean_up_tool.php` first, and restores the build file to 7695fdd. A hand upload in another order can too. The report cannot tell which.

## How can the window be closed?
- A. Write only the files whose CRC differs and the added ones: a build-to-build update shrinks to its changed files; the `development_mode.php` case goes. Cheap.
- B. Extract into a folder under `data/temp` on the same disk, prove it there, then `rename()` each file over its target: a request reads a whole old or whole new file, never a cut one. Costs the package's size in disk once.
- C. Order the writes: added files first, entry points (`init.php`, `functions.php`, root scripts) last; the rollback deletes added files in reverse order. Ends most "Failed opening required" cases, not the mix.
- D. Hold requests: a flag file from the start of the replace to the opcache reset, answered 503 with a short Retry-After by `router.php` and `init.php`. The only full guarantee; visitors and payment callbacks wait a few seconds. The flag check itself sits in files being replaced.
- E. Leave it, and have the problem report drop PHP errors logged inside a recorded replace window.
- A+B+C close all three without holding anyone; D is a product behaviour, the owner's call.

Related: docs/memory/platform/update-package-extraction.md, docs/memory/platform/update-backup-rollback.md, docs/memory/platform/maintenance-mode-health.md
