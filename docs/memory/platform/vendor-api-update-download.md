---
name: vendor-api-update-download
description: Download, backup and replace of a signed update (PR #3632): pg_vendor_update_steps(), fetch order, package file, refusals, security log, manifest shape
---

## What runs after the check step?
- `includes/panel/software.php` `download`, `backup`, `replace` read only `$_SESSION['software']['update']` (`pg_panel_software_update_pin()`; none: "Start the update again").
- `pg_vendor_update_download($pin, $state)` (`includes/fn/update_download.php`, a part a call: `update-download-in-parts.md`; when done its `pin` is the session pin plus the verified manifest's `git_ref`, `pg_vendor_update_pin_manifest()`) runs the pure `pg_vendor_update_steps($pin, $site, $keys, $observed, $from)` after each fetch: signature, manifest, download, package, zip_magic, zip_version (`update_steps.json`).
- A step whose observation is missing answers `pending`, so nothing is fetched before the checks ahead of it pass: manifest and signature addresses (`pg_vendor_update_url_ok()`: https, the base's host and effective port, no user info, backslash, blank or control byte) and a known key id come before any fetch; the package URL before the package.
- Manifest cap 64 KB, signature 32 KB (two signatures), package capped at the pinned size into `data/temp/<package_file>`. A manifest or signature that answered other than 200, or with an empty body, refuses as `*_unavailable` (`vendor-api-update-file-unavailable.md`).
- Signature step: `vendor-api-update-two-signatures.md`. `pg_vendor_update_verify()`: strict base64; P-256 SHA-256, P-384 SHA-384, others `false`; a curve OpenSSL lacks: `signature_unverifiable`.
- "Newer" is judged only at zip_version: newer than VERSION, or equal for Repair or for another beta build than the build file's (`update-beta-builds.md`).

## What is the manifest read as?
- `pg_vendor_manifest_read()`: JSON with `schema` 1, `version`, `channel`, `build` ('' when absent), optional `git_ref` ('' when absent; a tag or commit name without a slash, else no manifest) and `artifacts`, a list whose one entry of `kind` `update` gives size (int) and sha256; none or two is no manifest (`manifest_mismatch`).
- The release build's manifest fits (`release/release-packages.md`); `git_sha`, `min_from_version`, `key_id`, the `full` entry go unread.

## What do backup and replace do?
- Backup passes the pin's package to `pg_update_backup_create()`. Replace runs `pg_vendor_update_recheck()` (steps from `package`: size, sha256, in-ZIP version from the file on disk) right before `pg_extract_archive()`, so a file swapped after the download step is refused.
- `pg_vendor_update_forget()` deletes the run's own package and clears the pin after replace and after a refusal; after a broken line the part stays. The screen's retry starts at the check.

## Which failures are logged how?
- Download failure (cURL error, short body, a failed write): "Error while get files…", "cut short" or "disk may be full", no security line (`update-download-slow-line.md`).
- Refusal: `pg_vendor_update_refusal_message($reason, $http_status)`, one text per reason. `pg_vendor_update_security_event()` marks the log line "refused as a security event" for a complete answer that is not the pinned release (bad signature, unknown key, manifest, foreign host or status, package, not a zip, in-ZIP version); not for `signature_unverifiable`, `*_unavailable` or `not_newer`. A body past the cap counts as another size.

## Which keys?
- `pg_vendor_release_keys()`: `kp-2027a` and `kp-2027b`, each a P-384 and an SLH-DSA key (`vendor-api-release-keys.md`). A pin whose `sig_key_id` is another id is refused at the signature step as `unknown_key_id` (a security event), before any fetch.
- Nothing is offered until a release is signed: publishing adds the packages (`release/release-packages.md`), the owner signs them.

## Tests?
- `tests/vendor_update_steps_test.php`: vector cases, pending order, address rules, manifest shapes, test key pairs, a test ZIP, a file swapped before replace; the fetches: `tests/update_download_in_parts_test.php`.
