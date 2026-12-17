---
name: release-signature-slh-dsa-verifier
description: pg_slh_dsa_verify() and twin da_slh_dsa_verify(): SLH-DSA-SHA2-192s (FIPS 205) in plain PHP, raw or PEM key, NIST vectors; verifies line 2 of every release signature file
module: slh_dsa
---

## What does it verify?
- An SLH-DSA-SHA2-192s signature (FIPS 205), pure form only: `pg_slh_dsa_verify($message, $signature, $public_key, $context = '')` builds M' = 0x00, the context length, the context, the message. A release signature uses the empty context; the pre-hash form is never accepted.
- Answers `true` only when the signature verifies; any other input (wrong length, not a string, context over 255 bytes, a key of another set) is `false`, never an exception.
- Uses `hash()` with SHA-256 and SHA-512 only, so it runs on every supported PHP without OpenSSL. The 64-bit tree address is kept as an 8-byte string, so a 32-bit PHP gives the same answer.

## What does it take?
- Signature: the 16,224 raw bytes (not base64; the caller decodes the signature file's line).
- Public key: the 48 raw bytes PK.seed || PK.root, or the SubjectPublicKeyInfo PEM OpenSSL writes (OID 2.16.840.1.101.3.4.3.22, RFC 9909): an 18-byte DER prefix and the key. Another OID or length is refused.

## Where is the twin, and how are they kept equal?
- `download_assistant.php` at the root carries the same code as `da_slh_dsa_*` with `DA_SLH_DSA_*` constants, just above the `DA_FUNCTIONS_ONLY` return, because the assistant runs where Pinegrap is not installed.
- `tests/slh_dsa_test.php` runs every case against both names. A change to one is made to the other in the same PR.

## How is it tested?
- `tests/fixtures/slh_dsa/sha2_192s_sigver.json`: eight cases of NIST ACVP-Server's SLH-DSA-sigVer-FIPS205 (vsId 53, group 21, SHA2-192s external pure): two valid (one with a context), and one each of too small, too large, modified R, FORS, hypertree, message.
- A changed byte of message, signature (R, FORS, hypertree, last byte) or key (seed, root) refused; the PEM form accepted.
- One verify takes about 3 ms on PHP 8.3.

## Who calls it?
- `pg_vendor_update_verify_pair()` (`includes/fn/update.php`, which loads the module) and its twin `da_signature_verify_pair()` call it for line 2 of the signature file, the base64 of the raw signature, always, with or without OpenSSL (since #15794, `vendor-api-update-two-signatures.md`).
- Its answer goes to `pg_vendor_update_steps()` as `slh_dsa_verify_result`; nothing else calls it.

Related: docs/memory/plans/release-signing-keys.md, docs/memory/plans/release-signing-keys-second-signature.md, docs/memory/platform/download-assistant-signature.md
