---
name: security-scan-checkout-reference
description: Security Scan on a git checkout ahead of its release tag: the files git's index tracks join the reference, so a product file added after the tag is never quarantined (#16601)
module: security_scan_files
---

## What went wrong before?
- dev.pinegrap.com runs a git checkout. Its build file names the last beta tag, the reference is that tag's GitHub tree, and the checkout is hundreds of commits ahead of it.
- PHP files added since the tag (`includes/fn/notification_records.php`, `includes/fn/record_files.php`) read as "A PHP file the release does not carry" with Quarantine. Fix the selected moved `notification_records.php` to `data/quarantine/`; `DELETE /comments/{id}` then answered 500 after deleting (issue #16601).
- The Quarantine guard (`security-scan-build-reference.md`) refused only files of the reference, of another build, or loaded by the click's own request.

## What does the scan take as the reference now?
- `pg_security_files_reference()` passes `pg_security_checkout_places()` to `pg_security_files_reference_pick()`.
- `pg_security_checkout_find()`: a `.git` folder, or a `.git` file naming one (a worktree), in the software folder or the one above it; the software folder inside it is the prefix (`pinegrap/`); a SHA-256 repository is read from `objectformat` in its config.
- `pg_security_checkout_index_places()` reads git's index file (formats 2, 3 and 4) and gives the tracked paths under the prefix: the software's files at the commit the checkout stands on. Read once a request; 5,642 paths in 9 ms.
- With the GitHub tree current, the tracked paths join its `places` and the key gets `+checkout`. The key change clears at once the open unknown-file findings the joined list covers (`pg_security_files_cleared_ids()`).
- A checkout whose index cannot be read gives no reference: the tag cannot tell the software's files from foreign ones, so unknown files are not judged and Quarantine at the root or under `includes/` refuses (`no_reference`).
- No checkout: nothing changes. The dev reference stamped for this host still comes first.

## What stays reported?
- A PHP file git does not track is judged as before: listed as unknown and moved by Quarantine. A file planted in a checkout is untracked, so the scan's point holds.
- A tracked file is not read for shell marks, as a file of the tag's tree is not. Changed content of a tracked file is the integrity check's matter.

## What is not covered?
- Code ahead of the reference without git (files copied by hand) is chosen by the files on disk (`core/file-integrity-github-reference.md`, #15883); a module no tag has yet is still listed there. No product code is searched for a `require` of the file: 96 MB of PHP is too much for a click.

Tests: `tests/security_scan_checkout_test.php`.
