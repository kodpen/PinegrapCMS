---
name: vendor-api-release-keys
description: The two release key ids a signed update is verified with: kp-2027a and kp-2027b, each an ECDSA P-384 and an SLH-DSA-SHA2-192s key; where they live, fingerprints, retiring one, the test
---

## Which keys verify a release?
- `pg_vendor_release_keys()` (`includes/fn/update.php`): key id => pair, `ecdsa` (P-384) and `slh_dsa` (SLH-DSA-SHA2-192s), each the public PEM OpenSSL writes; `da_release_keys()` is its byte copy. Both signatures of a release are made by one id's pair (`vendor-api-update-two-signatures.md`).
- `kp-2027a` signs releases; `kp-2027b` is the spare, kept offline. The P-256 keys `kp-2026a` / `kp-2026b` (P5c, #10348) were dropped at once, with no bridging build (`workflow/decisions-made-product-243.md`); the beta sites move with `download_assistant.php`.
- The release answer names the signing key in `sig_key_id`, which the check step pins (`vendor-api-update.md`); the manifest's `key_id` (`release/release-packages.md`) is not read. The signature step refuses an id not in the list as `unknown_key_id`, a security event (`vendor-api-update-download.md`).

## Where do they live and how do they change?
- In the code only, never from config or the database; a key changes only with a release. A key is retired by a release signed with the other one that drops it.
- Before #10348 the list was empty, so every offered release was refused at `unknown_key_id`.

## What are their fingerprints?
- SHA-256 of the PEM text with its final newline: `kp-2027a` P-384 `dffc44a967727096e1fbf69acf32dd46097fe5fb5f01c1c51878ee2bda3010ba`, SLH-DSA `fbd4055f4a1fbb5923bd12ee26835d9a3f4f706d4e67344e099e9f3199eca66d`; `kp-2027b` P-384 `0bea36326a4b2e6ae6e7824b93dd5067876506fdebdb5ac2cd61b449c7851613`, SLH-DSA `d313807d7140f18482879f800b796a6f71261286f549b992389da4e7826754bd` (`vendor-api-release-keys-pq.md`).
- Production's keys must have the same fingerprints before the release (`vendor-api-decisions.md`).

## Tests?
- `tests/vendor_update_steps_test.php` `test_vendor_update_release_keys`: the two ids, each an id the release check reads and a pair; `ecdsa` EC on secp384r1, `slh_dsa` a 48-byte SLH-DSA-SHA2-192s key; the four fingerprints above, so an edit to a key fails. `tests/download_assistant_signature_test.php` compares `da_release_keys()` byte for byte. Test signing pairs are made at test time, never committed; the SLH-DSA test signature is NIST's vector.
