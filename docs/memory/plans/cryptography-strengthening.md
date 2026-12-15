---
name: cryptography-strengthening
description: Plan draft, not to be started (2026-12-15, the architect develops it): the December 2026 curve advisories; release keys off P-256, a certificate chain warning, passkeys, sealed values; CS1-CS6
---

## What is it for?
- 2026-12-02: the NSA (with CISA) told operators to speed up the move to post-quantum cryptography, naming discoveries of AI companies. 2026-12-03: Amazon, Anthropic, Apple, Cloudflare, Google, Microsoft, OpenAI and Oracle backed it. 2026-12-05: Anthropic and OpenAI said their models found weaknesses in the mathematics of some internet cryptography; no method published, "not an immediate threat", NIST's post-quantum standards untouched.
- Press and analyses, not the primary texts: the 256-bit elliptic curves are the ones named (P-256, X25519, Ed25519; DSA and old DH groups too); P-384, P-521 and RSA 3072 are the bridge, ML-KEM and ML-DSA the target. Symmetric ciphers, hashes, HMAC and password hashing are not named.
- Dates: Chrome and Edge refuse a certificate chain with an ECDSA P-256 CA key from 2027-03-15; Windows drops such roots on 2027-02-23.
- What the code uses today: `cryptography-strengthening-census.md`.

## What is in its scope?
- Only this repository's code. The vendor side (new key pairs, signing, what the API offers a beta site, its certificates) is not planned here; CS2 waits for its public keys.

## Steps proposed (not given out; the architect rewrites them)
- CS1 (S) Digest by key: `pg_vendor_update_verify()` and its twin `da_signature_verify()` take the digest from the key's curve (P-256 SHA-256, P-384 SHA-384) and refuse any other key; a pure test with throwaway pairs of both curves. No key changes.

- CS2 (S) after CS1, waits for the new public keys: `pg_vendor_release_keys()` and `da_release_keys()` hold the new P-384 key ids; `kp-2026a` and `kp-2026b` leave the list in the same PR, since a key left in the list stays a way in. Fingerprints into `platform/vendor-api-release-keys.md`. The build that carries it is the last one a beta site verifies with `kp-2026a`.

- CS3 (M) Certificate chain: `pg_ops_certificate_end()` reads the chain (`capture_peer_cert_chain`), not only the leaf's end date; System Status and the Certificate alert say when a CA certificate of the chain has an ECDSA P-256 key, with the date; a lighter note when the site's own key is P-256. The server does not send the root: it is looked up in the store `pg_ca_bundle_effective()` names, else told as not read.

- CS4 (S) Passkeys: `pg_webauthn_algorithms()` also takes ES384 (-35) and ES512 (-36) and offers them first; ES256 passkeys already stored keep working.

- CS5 (M) Sealed values, census first: every place that seals with AES-256-CBC and no MAC, its stored form and readers, then the steps that move them to the gateway secrets' GCM form (`commerce/payment-gateway-secrets.md`) through `platform/encryption-key-reseal-registry.md`. Not asked by the advisories.

- CS6 (S) Close-out, by the architect: lasting decisions to `platform/` and `core/`; the watch list becomes a topic file.

## What only waits (no step)?
- Web Push and Sign in with Apple (P-256 fixed by their standards), DKIM and the Fediverse key (RSA 2048), outgoing TLS (nothing pinned; the host's OpenSSL decides), the long-term value of RFC 3161 stamps (not read).

## Open questions (the architect's; the first three are the owner's)
- The release signature's curve: the vendor plan's decision 7 says ECDSA P-256 (`platform/vendor-api-decisions.md`). Proposed: P-384 with SHA-384 (`OPENSSL_ALGO_SHA384`; tried on PHP 8.3 only). A second, post-quantum signature now or later? ML-DSA needs OpenSSL 3.5 and PHP's support is not verified.
- Do the P-256 keys leave in the same build as proposed, and does the stable 2026.11.0 wait for that build to reach the beta sites?
- The priority: a 9 or a 10 is the owner's word (`workflow/plan-priority.md`); the two dates and the stable release press.
- CS3: System Status only, or the alert too? CS4: is anything shown for a stored ES256 passkey? CS5: this plan or its own?
