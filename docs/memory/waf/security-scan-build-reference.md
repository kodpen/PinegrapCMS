---
name: security-scan-build-reference
description: Security Scan reference - a tree counts only if it is the build on disk (no working copy, at most 10 files off); Quarantine guard; stale findings closed (#15868, #15883, #16601)
module: security_scan_files, security_scan_section
---

## What went wrong before #15868?
- A beta site updated to a newer build listed 49 product files as "unknown PHP file"; "Fix the selected" quarantined them and the whole site answered 500. The cached tree was taken by `version` alone, which beta builds share.

## Which reference does the scan take now?
- The cached tree counts only through `pg_integrity_reference_current()` (`includes/fn/system_status.php`), the integrity check's own test: its `key` equals `pg_integrity_reference_key(VERSION, pg_integrity_build_ref())`.
- `pg_security_files_reference_pick()` is the pure choice: the dev reference stamped for this host first (untouched), else that cache, else none. A cache of another key is no reference. The result carries `key` and `build_places` (the cache's `other_builds`).
- A picked GitHub tree then passes `pg_security_files_reference_counts()`: no reference (`refused` `working_copy` or `mismatch`) on a working copy (`pg_security_working_copy()`: `.git` folder or worktree file at `PG_FUNCTIONS_DIR` or above) or when `pg_integrity_tree_mismatches()` finds more than `PG_SECURITY_REFERENCE_MISMATCH_MAX` (10) files off. A stamped dev reference is never refused.
- Architect (2026-12-19, agent channel message 3917): a release tree is this build's reference only if the files on disk are that build. A working copy without a local reference, or a tree off by more than 10 files (builds differ in dozens, a hand fix in a few), takes the `no_reference` path. Only unknown, retired and shell-marked PHP findings and Quarantine; the hourly integrity check keeps the tree (else mass tampering turns yellow).
- Symptom (#16601): dev.pinegrap.com, a checkout past the last tag with only `hash_reference_github.json`, listed `includes/fn/notification_records.php` as unknown; "Fix the selected" quarantined it and API routes loading it answered 500.
- Which tag the cache holds is chosen by the files on disk (`file-integrity-github-reference.md`, #15883).

## What does Quarantine refuse?
- `pg_security_quarantine_move()` judges a `file_php_unknown` or `file_shell_mark` finding at the root or under `includes/` again at the click (`pg_security_quarantine_refusal()`), for the row's Quarantine and "Fix the selected".
- Refused, with a sentence (`pg_security_quarantine_refusal_text()`): no reference of this build (`no_reference`, which includes a refused tree, re-tested at the click through `pg_security_files_reference()`), the reference or another build of the version lists the file (`in_reference`: `places` or `build_places`, #15883), the running request loaded it (`loaded`, `pg_security_path_loaded()` on `get_included_files()`). A true unknown file there is still moved; upload findings are not affected.

## What happens when the reference changes build?
- The state keeps `reference_key` (running pass) and `last_reference_key` (last finished). `pg_security_files_begin()` restarts a pass whose key changes on the way.
- A refused tree closes the open `file_php_unknown`, `file_php_retired`, `file_shell_mark` rows at the root or under `includes/` at each step (`pg_security_files_unjudgeable_ids()`, `pg_security_files_clear_listed(null)`); the run line reads the no-reference sentence (`security-scan-no-reference.md`).
- A pass judged by another key than the last finished one first closes the open rows of those kinds that the new reference lists (`pg_security_files_cleared_ids()`, `pg_security_files_clear_listed()`). A state from before #15868 has no key, so its first pass clears too.

## What does "Fix the selected" say?
- Quarantine is always `asks` (never ticked, never a safe fix); its confirm line for a root or `includes/` place says the site stops working if the software needs the file.

Tests: `tests/security_scan_build_reference_test.php`.
