---
name: update-replace-window
description: How an update, Repair or rollback writes its files without a cut or missing file (staged, changed files renamed in, entry points last); the old window and its fatals
module: update
---

## How are the files written now?
- `pg_extract_archive()` (`includes/fn/update.php`), for Software Update, a beta build, Repair Software and the rollback, in calls of about 20 s (`update-replace-resumable.md`): the package is unpacked into `data/temp/update_stage_<12 hex>`, each entry proven there (size and CRC-32) and compared with the live file. The staged copy of an unchanged file is deleted at once.
- Only a file that is new or whose content differs from the disk's (`pg_update_changed_set()`, never a stored list) is written. An unchanged file and its opcache entry stay.
- The new files are first all brought next to their targets as `<name>.pg-new` (`pg_extract_archive_bring()`), with the mode of the file they replace, all or none: a full disk there refuses with nothing changed. Then each is renamed over its target in its own folder: a request reads the whole old file or the whole new one.
- Why two steps: `data/` may be another filesystem (Docker volume, mount, symlink), where PHP's `rename()` silently copies over the live file, truncating it. Never rename from `data/temp` straight onto a live file.
- One run at a time: a second one is refused while the first holds `data/temp/update_files.lock` or, between two calls, its claim (`update-replace-resumable.md`).
- Where a rename is refused (held open on Windows) the file is copied over its target, counted in `copied` and logged by the replace step.

## In what order?
- `pg_update_write_order()`: added files, changed ones, entry points (`pg_update_entry_is_entry_point()`: a file at the package's top or directly in `pinegrap/`), and `includes/migrations/versions.php` last.
- A rollback (`'reverse' => true`): files missing on the disk, entry points, the other files, `versions.php` last; then the files the update added are deleted in `pg_update_rollback_delete_order()`, the update's order reversed.
- Why the version list is last both ways: while it is ahead of `config.version` the panel sends every screen to the installer. A cut update keeps the panel, where it is run again, instead of an upgrade offered over a mixed tree; a cut rollback keeps the installer, which offers it again.

## What is checked before anything is written?
- Free disk of the staging folder (`pg_update_disk_enough()`): the unpacked package plus a tenth, at least 5 MB. An unknown free space does not refuse.
- The permission check (`update-package-extraction.md`), over the changed set only.

## What does a killed run leave, and who removes it?
- `update_stage_*` or `rollback_*` in `data/temp`, `.pg-new` files and the downloaded package. The next run removes them (`pg_extract_archive_sweep()`) with a Site Log line: `update-replace-resumable.md`.

## What did the old window explain?
- Before PR #17277 one `extractTo()` wrote over the live tree, truncating each file: "Failed opening required" for a file not written yet, "Call to undefined function" from a truncated one, and a rollback that deleted added files before the old entry points were back.

## How was it verified?
- `tests/update_replace_order_test.php`, `tests/update_replace_resumable_test.php`. Sandbox (2026-12-22): a 5,400-file package, `data/temp` on another disk, three files of another user, a sampler reading 780 files in a loop: update and rollback gave no cut and no missing file, and the old tree came back byte for byte.
- Not run: a full update through the panel, and Windows.

## What was not taken?
- Holding requests with a 503 during the replace: the owner's, asked only if a build with this still shows fatals inside a replace (architect, 2026-12-21, PR #17237). One that fails: `api/api-php-during-update.md`. Dropping errors logged in the window from the problem report.

Related: docs/memory/platform/update-package-extraction.md, docs/memory/platform/update-backup-rollback.md, docs/memory/platform/maintenance-mode-health.md
