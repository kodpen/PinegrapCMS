---
name: vendor-api-release-keys
description: The two release keys a signed update is verified with: ids kp-2027a and kp-2027b (ECDSA P-384), where they live, their fingerprints, how one is retired, the test
---

## Which keys verify a release?
- `pg_vendor_release_keys()` (`includes/fn/update.php`): key id => ECDSA P-384 public key PEM. `kp-2027a` signs releases; `kp-2027b` is the spare, kept offline. The P-256 keys `kp-2026a` / `kp-2026b` (P5c, #10348) were dropped at once, with no bridging build (`workflow/decisions-made-product-243.md`); the beta sites move with `download_assistant.php`.
- The release answer names the signing key in `sig_key_id`, which the check step pins (`vendor-api-update.md`); the manifest's `key_id` (`release/release-packages.md`) is not read. The signature step refuses an id not in the list as `unknown_key_id`, a security event (`vendor-api-update-download.md`).

## Where do they live and how do they change?
- In the code only, never from config or the database; a key changes only with a release. A key is retired by a release signed with the other one that drops it.
- Before #10348 the list was empty, so every offered release was refused at `unknown_key_id`.

## What are their fingerprints?
- SHA-256 of the PEM text with its final newline: `kp-2027a` `dffc44a967727096e1fbf69acf32dd46097fe5fb5f01c1c51878ee2bda3010ba`, `kp-2027b` `0bea36326a4b2e6ae6e7824b93dd5067876506fdebdb5ac2cd61b449c7851613` (the P-384 halves of `vendor-api-release-keys-pq.md`).
- Production's keys must have the same fingerprints before the release (`vendor-api-decisions.md`).

## Tests?
- `tests/vendor_update_steps_test.php` `test_vendor_update_release_keys`: the two ids, each an id the release check reads; EC on secp384r1; the fingerprints above, so an edit to a key fails. Test signing pairs are made at test time, never committed.
