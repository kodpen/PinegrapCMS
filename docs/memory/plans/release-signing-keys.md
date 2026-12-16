---
name: release-signing-keys
description: Plan (owner 2026-12-16): a release is verified with two signatures, ECDSA P-384 and SLH-DSA-SHA2-192s; the software's side, steps RK1-RK5, what the owner's side gives
priority: 7
---

## What is it for?
- Owner (2026-12-16, agent channel message 2707): "Yazılım tarafını kuantum sonrasına hazirlayalim"; he moves the beta sites by hand and the API's side is his (`workflow/decisions-made-product-243.md`).
- The December 2026 advisories, as the press reports them, name the 256-bit curves: method unpublished, "not an immediate threat", NIST's post-quantum standards untouched (`cryptography-strengthening.md`).
- A release is verified with `kp-2026a` or `kp-2026b`, both ECDSA P-256 (`platform/vendor-api-release-keys.md`). The signature is the one check that still holds when the API server or the connection is not the vendor's: whoever forges it chooses the code a site unpacks.

## What is decided?
- Two signatures: ECDSA P-384 with SHA-384 through OpenSSL, and SLH-DSA-SHA2-192s (FIPS 205) checked in plain PHP. Where PHP has `openssl_verify()` both are required. Why two and why that one: `release-signing-keys-second-signature.md`.
- No bridging build: RK2 drops `kp-2026a` and `kp-2026b` at once. The beta sites move once with `download_assistant.php`.
- A site without `openssl_verify()` updates on the second signature alone, and System Status warns (`workflow/decisions-made-product-244.md`). Until RK5 it is refused as today.
- Cheapest before the first signed stable release: 2026.4.10 holds no key and 2026.11.0 is the first to verify one.

## What is known of the code?
- `pg_vendor_update_verify()` (`includes/fn/update.php`) and its twin `da_signature_verify()` (root `download_assistant.php`) call `openssl_verify()` with `OPENSSL_ALGO_SHA256`. The keys are PEM by id in `pg_vendor_release_keys()` and `da_release_keys()`, byte copies.
- `OPENSSL_ALGO_SHA384` is in every PHP the software supports; the curve `secp384r1` depends on the site's OpenSSL (tried on PHP 8.3 with OpenSSL 3.0).
- The signature file is capped at 4 KB in both places (`pg_vendor_update_download()`, `da_fetch_small()`).

## Steps (claim as `[plan:release-signing-keys] RK<n> — <topic>`)
The plan's holder marks lines `free`; a line without the word waits.

- RK1 and RK4 landed (#15721, #15727): the digest follows the key's curve; `pg_slh_dsa_verify()` and its twin in `download_assistant.php`.

- RK2 (S) `free` The P-384 ids and PEMs of `platform/vendor-api-release-keys-pq.md` in both lists, their fingerprints in `tests/vendor_update_steps_test.php` and `platform/vendor-api-release-keys.md`; the P-256 keys go.

- RK5 (S) `free` after RK2: a key id names a pair, the SLH-DSA PEMs from the same file; the signature file carries two lines and both must verify; its cap rises to 32 KB; a failed second signature refuses like the first. Without `openssl_verify()`: `release-signing-keys-second-signature.md`.

- RK3 (S) Close-out, by the architect: decision 7's line in `platform/vendor-api-decisions.md`, `platform/download-assistant-signature.md`, `release/release-packages.md` (`RELEASE_KEY_ID`); this plan's files deleted.

## What did the owner's side give?
- 2026-12-16: `kp-2027a` (signs) and `kp-2027b` (the spare), each a P-384 and an SLH-DSA-SHA2-192s pair; the release answer's `sig_key_id` names the pair.
- A trial signature file under `kp-2027a` (agent channel messages 2763, 2764) was verified by the architect the same day: line 1 by OpenSSL 4.0.3 (`openssl_verify()`, SHA-384), line 2 by `pg_slh_dsa_verify()`; neither verifies under `kp-2027b` or with one space of the manifest changed.
- No release is cut between RK2 and RK5: RK2 alone refuses the two-line file, and the vendor signs no other.

## Open questions (asked when the step is claimed)
- None.

Related: docs/memory/plans/cryptography-strengthening.md
