---
name: cryptography-strengthening
description: Plan draft, not to be started (2026-12-15, the architect develops it): the December 2026 curve advisories; a certificate chain warning, passkey algorithms, sealed values, what only waits; CS1-CS4
---

## What is it for?
- 2026-12-02: the NSA (with CISA) told operators to speed up the move to post-quantum cryptography, naming discoveries of AI companies. 2026-12-03: Amazon, Anthropic, Apple, Cloudflare, Google, Microsoft, OpenAI and Oracle backed it. 2026-12-05: Anthropic and OpenAI said their models found weaknesses in the mathematics of some internet cryptography; no method published, "not an immediate threat", NIST's post-quantum standards untouched.
- Press and analyses, not the primary texts: the 256-bit elliptic curves are the ones named (P-256, X25519, Ed25519; DSA and old DH groups too); P-384, P-521 and RSA 3072 are the bridge, ML-KEM and ML-DSA the target. Symmetric ciphers, hashes, HMAC and password hashing are not named.
- Dates: Chrome and Edge refuse a certificate chain with an ECDSA P-256 CA key from 2027-03-15; Windows drops such roots on 2027-02-23.
- What the code uses today, place by place: `cryptography-strengthening-census.md`.

## What is in its scope?
- Everything of the advisories that this repository's code answers. The release signature has its own drafts, `release-signing-keys.md` and `release-signing-keys-second-signature.md` (RK1 to RK5); this file holds the rest.
- The vendor side (key pairs, signing, what the API offers a beta site, its certificates) is not planned here.

## Steps proposed (not given out; the architect rewrites them)
- CS1 (M) Certificate chain: `pg_ops_certificate_end()` reads the chain (`capture_peer_cert_chain`), not only the leaf's end date; System Status and the Certificate alert say when a CA certificate of the chain has an ECDSA P-256 key, with the date; a lighter note when the site's own key is P-256. The server does not send the root: it is looked up in the store `pg_ca_bundle_effective()` names, else told as not read. A pure function gives the verdict from the parsed keys.

- CS2 (S) Passkeys: `pg_webauthn_algorithms()` also takes ES384 (-35, P-384 with SHA-384) and ES512 (-36, P-521 with SHA-512) and offers them first; the key check of `includes/webauthn/cose.php` learns both curves; ES256 passkeys already stored keep working.

- CS3 (M) Sealed values, census first: every place that seals with AES-256-CBC and no MAC, its stored form and readers, then the steps that move them to the gateway secrets' GCM form (`commerce/payment-gateway-secrets.md`) through `platform/encryption-key-reseal-registry.md`. Not asked by the advisories; a hardening of its own.

- CS4 (S) Close-out, by the architect: lasting decisions to `platform/` and `core/`; the watch list below becomes a topic file.

## What only waits (no step)?
- Web Push and Sign in with Apple: P-256 is fixed by RFC 8291 and 8292 and by Apple; a notification carries nothing secret meanwhile.
- DKIM and the Fediverse key: RSA 2048, short-lived signatures; RSA is not on the reported lists.
- Outgoing TLS: nothing is pinned, the host's OpenSSL decides; a System Status line naming the OpenSSL version could tell an operator whether the hybrid key exchange is there.
- The long-term value of the RFC 3161 stamps on signed forms: not read.

## Open questions (the architect's)
- The priority, for the owner: a 9 or a 10 is his word (`workflow/plan-priority.md`); the two dates press for CS1.
- CS1: System Status only, or the Certificate alert too, and from which day?
- CS2: is anything shown for a stored ES256 passkey?
- CS3: this plan or one of its own?

Related: docs/memory/plans/release-signing-keys.md
