---
name: update-package-extraction
description: How update packages must be downloaded and extracted (pg_extract_archive, pg_looks_like_zip) so a partial install is never reported as success.
---

## Why did updates silently leave missing files?
- `extractTo()` returns a bool and the old code never checked it. Extraction stops at the first entry it cannot write (locked file, permission, full disk, `open_basedir`), everything after is never created, yet the screen said "update complete". A half-finished install then needs manual repair.

## What does `pg_extract_archive()` (`includes/fn/update.php`) prove, in order?
1. Opens with `ZipArchive::CHECKCONS`: a corrupt/partial package is rejected before touching a single file, never half-applied.
2. Free disk for the unpacked package, then `extractTo()` into a staging folder under `data/temp`, its return value checked and every staged entry proven by size and CRC-32. Nothing live is written yet.
3. Only the files that differ from the disk are renamed into place, then each is looked up on disk with the archive's size and CRC-32. This catches the real partial write; `extractTo()` can return `true` on some platforms even when entries were skipped. Order and staging: `update-replace-window.md`.

## What happens to a file on disk that cannot be written?
- Checked over the changed set only. After `chmod` 0644, a file still not writable is removed when its folder takes new files (deleting needs only the folder), else it is `blocked`. The removal waits until every entry was checked, and `pg_extract_archive_clear()` renames them all aside first and back when one refuses: a refusal ("Nothing was changed") deletes nothing.
- Why: the files were deleted one by one during the check, so a later blocked entry stopped the update, the repair or the Repair Software rollback with those files gone and the site broken. Test: `tests/update_extract_entry_test.php`.

## Which entry names does it accept?
- Before anything else, every entry (directories too) must pass `pg_update_safe_entry()`: a plain relative path, no `..` or `.` segment, no leading `/`, drive letter, empty segment or NUL. One that fails refuses the whole archive (`blocked` names it), nothing written.
- Why: the permission check, its repair (`unlink` of a read-only target) and the proof after extraction joined the raw name to the destination, so a `../` entry made them touch and delete a file outside it, while `extractTo()` rewrites such names on its own terms. The package is signed and the rollback archive hashed, so this is the last fence, not the first. `download_assistant.php` carries the same check inline. Test: `tests/update_extract_entry_test.php`.

## What download-side silent failures were closed?
- HTTP status was never checked (a 403/404 body was written as a `.zip`); a short transfer did not return `false` so it counted as success; the `fopen(...,'x')` return and the `fwrite()` byte count were ignored.

## What must a package download check?
- Before processing a downloaded package verify HTTP 200, the expected byte count and the `PK` signature (`pg_looks_like_zip()`). Always extract via `pg_extract_archive()`.
- The package is the pinned release's, in `data/temp/vendor_update_<16 hex>.zip`, signed, hashed and version-checked before backup and again right before `pg_extract_archive()` (`vendor-api-update-download.md`).
- `download_assistant.php` must run standalone, so it carries its own copy of the same logic.

Related: docs/memory/platform/update-channel-stable-beta.md
