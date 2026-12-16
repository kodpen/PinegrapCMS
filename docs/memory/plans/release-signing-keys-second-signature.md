---
name: release-signing-keys-second-signature
description: Plan release-signing-keys: why a release carries a second, post-quantum signature (SLH-DSA-SHA2-192s, checked in plain PHP) beside the curve; what PHP can verify, the size
---

## Why a second signature, and why from the start?
- P-384 is the same kind of mathematics as P-256: whether the weakness the advisories name reaches it is not published. With a signature of another kind beside it, one flaw alone opens nothing: the curve covers a fault in a new verifier, the second signature covers the curve. Both must verify wherever the site's PHP can check both.
- A change of keys is cheap now: no stable release holds a key and the beta sites move by hand (`release-signing-keys.md`). Later, every change is a release signed with the old key.

## What can a site's PHP verify?
- ML-DSA and SLH-DSA through `openssl_verify()` need PHP 8.4 or later with OpenSSL 3.5 or later (The PHP Foundation, 2026-12-08). The software runs from PHP 7.1 on and on hosts with an older OpenSSL, so neither can be the only check through OpenSSL.
- ML-DSA in plain PHP would need SHAKE, which PHP's hash extension lacks (`sha3-*` only, seen on PHP 8.3), and hand-written lattice arithmetic: not taken.
- SLH-DSA-SHA2 (FIPS 205) needs SHA-256 and SHA-512 alone, so its verifier is plain PHP on every supported version, with no OpenSSL. Its security rests on the hash function only, with no curve and no lattice.
- It is stateless. LMS and XMSS are not taken: a signing state restored from a backup breaks them.

## Which parameter set?
- Architect (2026-12-16): SLH-DSA-SHA2-192s. It stands beside P-384 at the same strength, and the "s" sets are the ones that are cheap to verify, which is all a site does. 128s would save 8 KB a release and nothing else.
- In this set F and PRF are SHA-256, H, T and the message hash SHA-512 (FIPS 205, section 11.2); verifying uses no HMAC.

## What does it cost?
- Size: the signature is 16,224 bytes, 21,632 characters in base64 (P-384: about 100 bytes); the public key 48 bytes. The signature file's 4,096-byte cap rises to 32 KB.
- A verifier of a few hundred lines and its twin in `download_assistant.php`; verifying is a few thousand hash calls (estimate, not measured).
- The vendor signs with both keys. One signature file carries both, a line each, so the release answer keeps its fields.

## What exactly is signed, and in which form?
- The manifest's bytes, by both keys. The second signature is the pure form with an empty context (FIPS 205, `slh_verify`), never the pre-hash form; signing may be randomized.
- The signature file: line 1 the base64 of the DER P-384 signature, line 2 the base64 of the 16,224 raw bytes; strict base64, blanks ignored.
- The software keeps each public key as the PEM OpenSSL writes; the verifier takes the 48 raw bytes out of it. RK4 tests the external form with NIST's vectors, RK5 the two lines.

## What does a site without OpenSSL do? (RK5)
- Owner (2026-12-16, poll 2720): it updates on the second signature alone (`workflow/decisions-made-product-244.md`).
- Both verifiers: with `openssl_verify()` both lines must verify; without it the second line alone. A site that has it never skips the first line, whatever the answer says.
- System Status: the update check's line warns "Updates are verified with one signature: this server's PHP has no OpenSSL." Screen check: that line, dark and light.

## What may the product say?
- "Updates are verified with a classical and a post-quantum signature (SLH-DSA, FIPS 205)", once RK5 has landed and a release is signed so. Never "post-quantum encryption": stored values, passkeys and connections are not.

Related: docs/memory/plans/release-signing-keys.md, docs/memory/plans/cryptography-strengthening.md
