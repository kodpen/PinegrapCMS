---
name: release-signing-keys
description: Plan draft, not to be started (2026-12-15, the architect develops it): release keys kp-2026a and kp-2026b are ECDSA P-256; the software's side of a stronger signature; draft steps RK1-RK3
---

## What is it for?
- The NSA asked on 2026-12-02 for a faster move to post-quantum cryptography, naming discoveries of AI companies. Anthropic and OpenAI said on 2026-12-05 that their models found weaknesses in the mathematics of some cryptography in use: method unpublished, "not an immediate threat", NIST's ML-KEM and ML-DSA not affected.
- Press reports name a weaker kind of elliptic curve. The NSA's inventory list, as reported, flags curves other than P-384 and P-521; Chrome and Edge stop trusting certificate authority keys on P-256 from 2027-03-15.
- A release is verified with `kp-2026a` or `kp-2026b`, both ECDSA P-256 (`platform/vendor-api-release-keys.md`). The signature is the one check that still holds when the API server or the connection is not the vendor's: whoever forges it then chooses the code a site unpacks.

## What is known?
- 2026.11.0 is the first version that verifies a signature; 2026.4.10 holds no key. A beta signed with these keys is out, the stable release is not (stated 2026-12-15): beta sites and `development` builds after #10348 hold the two keys.
- `pg_vendor_update_verify()` (`includes/fn/update.php`) and its twin `da_signature_verify()` (root `download_assistant.php`) always call `openssl_verify()` with `OPENSSL_ALGO_SHA256`. The keys are PEM by id in `pg_vendor_release_keys()` and `da_release_keys()`, byte copies.
- P-384 with SHA-384 signs and verifies on PHP 8.3 with OpenSSL 3.0 (tried 2026-12-15). `OPENSSL_ALGO_SHA384` is in every PHP the software supports; the curve `secp384r1` depends on the site's OpenSSL.
- The signature file is capped at 4 KB in both places: an ML-DSA-65 signature (3,309 bytes, 4,412 in base64) does not fit. A second signature and what PHP can verify: `release-signing-keys-second-signature.md`.
- Which key signs, the key ids, the answer's `sig_key_id` and the signing itself are the vendor's (`platform/vendor-api-decisions.md`). This plan holds only what the software's code does.

## Draft steps (not given out; claimed as `[plan:release-signing-keys] RK<n> — <topic>` once the architect opens them)
- RK1 (S) The digest follows the key: both verifiers read the key's curve, use SHA-384 for P-384 and SHA-256 for P-256, and refuse any other key; a site whose OpenSSL lacks the curve answers `signature_unverifiable`. Tests with throwaway pairs of both curves. No key changes, so it can land before the vendor's new keys exist.

- RK2 (S) after RK1 and the vendor's new public keys: their ids and PEMs in both lists, their fingerprints in `tests/vendor_update_steps_test.php` and in `platform/vendor-api-release-keys.md`. The P-256 keys go or stay as the second open question is answered.

- RK3 (S) Close-out, by the architect: decision 7's line in `platform/vendor-api-decisions.md`, `platform/download-assistant-signature.md` and `release/release-packages.md` (`RELEASE_KEY_ID`) corrected; this file deleted.

## What does it wait for?
- The owner's answer to the first question, and the vendor's side (new keys, the release answer naming them), which is settled outside this repository.

## Open questions (the architect's, for the owner)
- Decision 7 of the vendor plan says "ECDSA P-256 signed packages". Does the first signed release move to P-384 with SHA-384, and must that be so before 2026.11.0 ships?
- Stated 2026-12-15: the beta sites are few and in the vendor's hands. Proposed: no bridging build; RK2 drops `kp-2026a` and `kp-2026b` at once and those sites move once with `download_assistant.php`, which leaves `data/update_build.json` as it was. To confirm.
- Is a second, post-quantum signature wanted from the first signed stable release? Its questions: `release-signing-keys-second-signature.md`.
- The plan's priority: only the owner names a 9 or a 10 (`workflow/plan-priority.md`).

Related: docs/memory/plans/cryptography-strengthening.md
