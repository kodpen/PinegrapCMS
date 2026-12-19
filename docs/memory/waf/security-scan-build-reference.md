---
name: security-scan-build-reference
description: Security Scan after another build of one version - reference chosen by the files on disk, Quarantine guard for any build's files, stale findings closed (#15868, #15883)
module: security_scan_files, security_scan_section
---

## What went wrong before #15868?
- A beta site updated to a newer build of 2026.11.0 listed 49 of the product's own files (`comment_like.php`, `includes/fn/slh_dsa.php` …) as "unknown PHP file". "Fix the selected" moved them to `data/quarantine/` and the whole site answered 500, the panel and Restore included.
- Cause: `pg_security_files_reference()` took the cached GitHub tree when its `version` matched; beta builds share the version, so for up to 12 hours the new build was judged by the previous build's tree.

## Which reference does the scan take now?
- Only through `pg_integrity_reference_current($cache, $version, $git_ref)` (`includes/fn/system_status.php`), the one test the integrity check uses too: the cache's `key` (its `version` when an old cache has none) equals `pg_integrity_reference_key(VERSION, pg_integrity_build_ref())`.
- `pg_security_files_reference_pick()` is the pure choice: the dev reference stamped for this host first (untouched), else that cache, else none. A cache of another key is no reference (`security-scan-no-reference.md`). The result carries `key` (`local:<version>` or the cache key) and `build_places` (the cache's `other_builds`).
- Which tag the cache holds is chosen by the files on disk, not by the build file alone (`file-integrity-github-reference.md`, #15883): files of a newer build put in place by hand left the record at the older build, and its 50 added files read as unknown PHP files on a live beta.

## What does Quarantine refuse?
- `pg_security_quarantine_move()` judges a `file_php_unknown` or `file_shell_mark` finding at the root or under `includes/` again at the click (`pg_security_quarantine_refusal()`), so the row's Quarantine and "Fix the selected" both pass it.
- Refused, with a sentence (`pg_security_quarantine_refusal_text()`): no reference of this build (`no_reference`), the reference or another build of the version lists the file (`in_reference`: `places` or `build_places`, #15883), the running request loaded it (`loaded`, `pg_security_path_loaded()` on `get_included_files()`). A true unknown file there is still moved; upload findings are not affected.
- On a git checkout the files git tracks are in the reference too (`security-scan-checkout-reference.md`, #16601).

## What happens when the reference changes build?
- The state row keeps `reference_key` (the running pass) and `last_reference_key` (the last finished pass). `pg_security_files_begin()` starts a pass, or starts it again when the key changes on the way, so no pass finishes judged by two lists.
- A pass judged by another key than the last finished one first closes (gone) the open `file_php_unknown`, `file_php_retired`, `file_shell_mark` rows at the root or under `includes/` that the new reference lists (`pg_security_files_cleared_ids()`, `pg_security_files_clear_listed()`). A state from before #15868 has no key, so its first pass clears too.

## What does "Fix the selected" say?
- Quarantine is always `asks` (never drawn ticked, never run as a safe fix). Its confirm line for a root or `includes/` place reads "… is moved to quarantine out of the software's own folder; the site stops working if the software needs it".

Tests: `tests/security_scan_build_reference_test.php`.
