---
name: update-replace-window
description: How an update, Repair or rollback writes its files without a cut or missing file (staged, changed files renamed in, entry points last); the old window and its fatals
module: update
---

## How are the files written now?
- `pg_extract_archive()` (`includes/fn/update.php`), for Software Update, a beta build, Repair Software and the rollback: the package is unpacked into `data/temp/update_stage_<12 hex>` (same disk as the web root), proven there (size and CRC-32 of every entry), and compared with the live tree.
- Only a file that is new or whose content differs (`pg_update_changed_set()`: size, then SHA-256 of both) is moved into place with `rename()`: a request reads the whole old file or the whole new one, never a cut one. An unchanged file is not touched; its opcache entry stays.
- Repair compares with the file on the disk, never with a stored list, so a file changed by hand is rewritten.
- Where a rename is refused (a file held open on Windows) the file is copied over its target as before, counted in `copied` and logged by the replace step.

## In what order?
- `pg_update_write_order()`: added files first, changed ones next, entry points last (`pg_update_entry_is_entry_point()`: a file at the package's top, or directly in `pinegrap/`: `init.php`, `functions.php`, every root script). Package order inside each group.
- A rollback (`'reverse' => true`) walks the same states back: entry points first, then the other files; then the files the update added are deleted in `pg_update_rollback_delete_order()`, the update's order reversed. The old `init.php` is in place before a file only the new one required goes.

## What is checked before anything is written?
- Free disk (`pg_update_disk_enough()`): the unpacked package plus a tenth, at least 5 MB, in the folder the staging is made in. Too little refuses with a sentence; nothing changed. An unknown free space (`disk_free_space` disabled) does not refuse.
- The permission check (`update-package-extraction.md`) runs over the changed set only.

## How long was the window before, and what did it explain?
- Before PR #17277 one `extractTo()` wrote every file of the package over the live tree, entry by entry in package order, truncating each and writing it in 8 KB pieces. It lasted 1.3 s on a sandbox (5,594 files); a sampler saw `functions.php` at 8,192 of 30,626 bytes.
- "Failed opening required `includes/workspace/flow_change_events.php`" in `bootstrap.php` (written 83 entries before the file it requires) and "Call to undefined function pg_development_mode()" (a truncated `development_mode.php` compiles to nothing): the in-place writing. Closed by rename and the order.
- "Failed opening required `includes/fn/clean_up_tool.php`" in `maintenance_scan_fix.php`: a rollback that deleted the added files in package order before the old entry points were back. Closed by the reverse order.

## How was it verified?
- `tests/update_replace_order_test.php`: the changed set, both orders, the delete order, the disk check, and over a scratch tree that an unchanged file is untouched and a changed one is renamed in.
- Sandbox (2026-12-21): a package of `pinegrap/` at `development` over a tree of 2026-12-18 (784 of 5,600 files differ), a sampler reading every file in a loop: update, rollback, update again and a Repair with one file changed by hand gave no cut and no missing file; the rollback left the old tree byte for byte. The old `extractTo()` over the same tree gave three cut files.
- Not run: a full update through the panel with PHP requests on a database.

## What was not taken?
- Holding requests with a 503 during the replace: the owner's, asked only if a build with this still shows fatals inside a replace (architect, 2026-12-21; the window was found and measured in PR #17237). Dropping errors logged in the window from the problem report: not taken.

Related: docs/memory/platform/update-package-extraction.md, docs/memory/platform/update-backup-rollback.md, docs/memory/platform/maintenance-mode-health.md
