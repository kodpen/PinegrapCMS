---
name: integrity-beta-build-update
description: Integrity check and Security Scan across a beta-to-beta update (PR #17242): reference, refresh, when the result turned to missing_or_tampered_files, the update_replacing mark
module: system_status, update
---

## Which reference do the integrity check and the Security Scan use on a beta build?
- One cached tree, `data/temp/hash_reference_github.json`, kept under `pg_integrity_reference_key()` (version `@` the build file's `git_ref`). The integrity check fetches it; the Security Scan only reads it, and only when its key is the running build's and it is at most 10 files off the disk (`waf/security-scan-build-reference.md`). How the tag is chosen: `core/file-integrity-github-reference.md`.

## When is it refreshed after an update?
- On the first hourly check after the replace step writes `data/update_build.json`: the new `git_ref` changes the key, the old tree no longer counts, GitHub is asked at once (the hourly attempt limit is per key) and the new stamp drops the cached result. A Repair or a rollback also deletes `hash_reference_state.json`.
- Followed by reading and with the real trees (13 Dec build `7695fdd` to 18 Dec `bbd8a88`, files written over, none deleted): after the update the check chose the new tag with 0 files off, also while the build file still named the old build or was missing.

## When did the result turn to missing_or_tampered_files?
- 1. A site with no build file on a beta build older than the newest three betas: only those three were asked, the closest was off by 528 files. Fixed: older betas are asked until one matches (`core/file-integrity-github-reference.md`). Repair Software also clears it, by writing the build file.
- 2. A check inside the update's window, between the first file written and the build file naming the new build: half the files are new, 379 off in the simulation. The `integrity` alert's pending-upgrade guard did not cover it, as the version does not change between two betas. Fixed: the `update_replacing` mark below.
- Between the build file and the upgrade screen (config.version set back an entry) the check answers `success`: the new build's ref is asked first.

## What is the update_replacing mark?
- `data/temp/update_replacing.json` (`pg_update_replacing_mark()`, `includes/fn/update.php`), written before `pg_extract_archive()` by the replace step of Software Update and Repair Software (`includes/panel/software.php`) and by `pg_update_rollback()`; cleared by `pg_vendor_update_finish()`, on an extraction or build-file error, and at the end of a rollback.
- While it is under 900 s old (`PG_UPDATE_REPLACING_MAX`), `check_directory_file_integrity()` hashes and fetches nothing and returns its last answer, and `pg_ops_alerts_check_integrity()` raises nothing. A mark left by a replacement that died half way stops counting after that. Tests: `tests/update_replacing_test.php`.

## What about security_finding?
- Files a previous build had and the new one dropped stay on disk (the update deletes none): `file_php_retired` until Clean Up removes them (`waf/security-scan-retired-files.md`), by design.

## What would a problem report have had to hold to answer this without a sandbox?
- With the integrity result: how many files differ and a few of their paths, the tag the tree was taken from and its key, whether `data/update_build.json` exists, and when the check ran against the last update's time. With the build and `git_ref` the report already carries, those tell a stale reference, a mid-update check and real changes apart. For `integrity`, `security_finding` and `maintenance_scan`: the finding kinds and counts, not the code alone.

## What is left to watch?
- The tag's recursive tree is 4.8 MB (18,962 entries, Dec 2026); GitHub truncates at 7 MB, and a truncated tree gives `unable_to_fetch_reference` (yellow) on every site.

Related: docs/memory/core/file-integrity-github-reference.md, docs/memory/platform/update-beta-builds.md
