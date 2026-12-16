---
name: vendor-api-update-two-signatures
description: Updates verify two signatures (P-384, SLH-DSA-SHA2-192s) from one two-line file; without openssl_verify() the second alone, with a System Status warning
module: update
---

## What does the signature file hold?
- Two lines: line 1 the base64 of the DER P-384 signature, line 2 the base64 of the 16,224 raw SLH-DSA-SHA2-192s bytes (pure form, empty context), both of the manifest bytes. Blanks and empty lines are ignored; any other count of lines verifies nothing (`pg_vendor_update_signature_lines()`, twin `da_signature_lines()`).
- Its cap is 32 KB in `pg_vendor_update_download()` and `da_signature_state()` (was 4 KB; the second line alone is 21,632 characters).

## Which signatures must verify?
- `pg_vendor_update_verify_pair($manifest, $file, $pair, $openssl, $curves)` gives `openssl_verify_result` (line 1, `pg_vendor_update_verify()`; null without OpenSSL) and `slh_dsa_verify_result` (line 2, `pg_slh_dsa_verify()`). The pair is the pinned `sig_key_id`'s (`vendor-api-release-keys.md`).
- `pg_vendor_update_steps()` signature step: where PHP has `openssl_verify()` line 1 must give 1 and line 2 must verify; a curve OpenSSL lacks refuses as `signature_unverifiable` whatever line 2 says. Without `openssl_verify()` line 2 alone must verify. Any other result is `signature_invalid`, a security event, the same for either line.
- `download_assistant.php` `da_signature_verdict()`: the same rule over every pair of `da_release_keys()`; a pair this OpenSSL cannot check gives `openssl`. No OpenSSL is no longer a refusal there either. `da_signed_manifest_verdict()` reads the manifest once the signatures verified.

## Why may a site without OpenSSL update?
- Owner (2026-12-16): such a site updates on the second signature alone (`workflow/decisions-made-product-244.md`). Before, it was refused as `signature_unverifiable`; that reason now means an OpenSSL without the P-384 curve, and its text says so.

## What does System Status show?
- `pg_update_one_signature_warning()` gives "Updates are verified with one signature: this server's PHP has no OpenSSL." when PHP has no `openssl_verify()`, '' otherwise. The Software Update check that would be green turns amber with that text; any other state carries it as a warning row. The score does not change.

## Tests?
- `tests/vendor_update_steps_test.php`: `test_vendor_update_signature_lines`, `test_vendor_update_signature_pair` (a P-384 pair made at test time, NIST's SLH-DSA vector as the second line), `test_vendor_update_one_signature_site`. The vendor's `update_steps.json` stays byte for byte: the test gives its baseline a verified second signature and reads its `openssl_verify_missing` case as `extract`.
- `tests/download_assistant_signature_test.php` `test_download_assistant_signature_pair`: the same files through the assistant, which answers as the software does.
