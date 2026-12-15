---
name: release-signing-keys-second-signature
description: Plan release-signing-keys, draft not to be started: a second, post-quantum release signature (SLH-DSA, checked in plain PHP) beside the curve; what PHP can verify, sizes, draft steps RK4-RK5
---

## Why a second signature, and why from the start?
- P-384 is the same kind of mathematics as P-256: whether the weakness the advisories name reaches it is not published. With a signature of another kind beside it, one flaw alone opens nothing: the curve covers a fault in a new verifier, the second signature covers the curve. Both must verify.
- A change of keys is cheap now: no stable release holds a key and the beta sites move by hand (`release-signing-keys.md`). Later, every change is a release signed with the old key.
- Once both ship, the product may say "updates are verified with a classical and a post-quantum signature (SLH-DSA, FIPS 205)"; never "post-quantum encryption", since stored values, passkeys and connections are not.

## What can a site's PHP verify?
- ML-DSA and SLH-DSA through `openssl_verify()` need PHP 8.4 or later with OpenSSL 3.5 or later (The PHP Foundation, 2026-12-08). The software runs from PHP 7.1 on and on hosts with an older OpenSSL, so neither can be the only check through OpenSSL.
- ML-DSA in plain PHP would need SHAKE, which PHP's hash extension lacks (`sha3-*` only, seen on PHP 8.3), and hand-written lattice arithmetic: not proposed.
- SLH-DSA-SHA2 (FIPS 205) needs SHA-256 and SHA-512 alone, so its verifier can be plain PHP on every supported version, with no OpenSSL. Its security rests on the hash function only, with no curve and no lattice.
- It is stateless. LMS and XMSS are not proposed: a signing state restored from a backup breaks them.

## What does it cost?
- Size: an SLH-DSA-SHA2-128s signature is 7,856 bytes, 192s 16,224 (P-384: about 100). The signature file's 4,096-byte cap (`pg_vendor_update_download()`; `da_fetch_small()` in `download_assistant.php`) rises; 32 KB is proposed.
- A verifier of a few hundred lines in a new `includes/fn/` module and its twin in `download_assistant.php`, tested against NIST's published vectors; verifying is a few thousand hash calls (estimate).
- The vendor signs with both keys. One signature file can carry both, a line each, so the release answer keeps its fields and `sig_key_id` names the pair.

## Draft steps it would add (before RK3; the architect rewrites them)
- RK4 (M) The verifier: a pure `pg_slh_dsa_verify($message, $signature, $public_key)` for one parameter set, NIST's vectors as its test, the twin in `download_assistant.php`.

- RK5 (S) after RK2 and RK4: a key id names a pair, both lines of the signature file are required, the cap rises; a release whose second signature fails is refused like the first.

## Open questions (the architect's, for the owner)
- Is the second signature wanted from the first signed stable release, as proposed, or later?
- Which parameter set: 128s (smaller) or 192s (more margin)?
- A site without OpenSSL is refused today (`signature_unverifiable`; decision 7 of the vendor plan, `platform/vendor-api-decisions.md`). With a verifier in plain PHP, may the second signature alone let such a site update?

Related: docs/memory/plans/release-signing-keys.md, docs/memory/plans/cryptography-strengthening.md
