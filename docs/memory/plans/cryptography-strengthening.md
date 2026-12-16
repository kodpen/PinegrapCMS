---
name: cryptography-strengthening
description: Plan (owner 2026-12-16): the December 2026 curve advisories but the release signature: a certificate chain warning, passkey algorithms, the sealed values' census; steps CS1-CS4
priority: 6
---

## What is it for?
- Owner (2026-12-16, agent channel message 2707): "Yazılım tarafını kuantum sonrasına hazirlayalim" (`workflow/decisions-made-product-243.md`).
- 2026-12-02: the NSA (with CISA) told operators to speed up the move to post-quantum cryptography. 2026-12-05: Anthropic and OpenAI said their models found weaknesses in the mathematics of some internet cryptography; no method published, "not an immediate threat", NIST's post-quantum standards untouched.
- Press and analyses, not the primary texts: the 256-bit elliptic curves are the ones named (P-256, X25519, Ed25519); P-384, P-521 and RSA 3072 are the bridge, ML-KEM and ML-DSA the target. Symmetric ciphers, hashes, HMAC and password hashing are not named.
- Dates as reported: Chrome and Edge refuse a chain with an ECDSA P-256 CA key from 2027-03-15; Windows drops such roots on 2027-02-23.
- What the code uses today, place by place: `cryptography-strengthening-census.md`. The release signature: `release-signing-keys.md`. The vendor's side is not planned here.

## What is decided? (architect, 2026-12-16)
- CS1 tells in System Status and in the Certificate alert from the day it lands: the alert once a certificate, only for a CA key of the chain, never for the site's own key.
- No date is printed that the step did not read on the browser maker's own page; unread, the sentence names the key and no date.
- CS2 shows nothing for a stored ES256 passkey: it keeps working, and many authenticators offer nothing else.
- System Status, the certificate's check: it warns "A certificate authority in this site's chain uses a P-256 key" with what to ask the certificate's provider for; the site's own key on P-256 is a quiet line of the check's detail, no warning.
- Sealed values are not asked by the advisories. CS3 was their census; CS6 to CS8 move the stored forms.

## Steps (claim as `[plan:cryptography-strengthening] CS<n> — <topic>`)
The plan's holder marks lines `free`; a line without the word waits.

- CS1 (M) `free` Certificate chain: `pg_ops_certificate_end()` reads the chain (`capture_peer_cert_chain`), not only the leaf's end date; a pure function gives the verdict from the parsed keys. The server does not send the root: it is looked up in the store `pg_ca_bundle_effective()` names, else told as not read. Screen check: System Status with each verdict.

- CS2 (S) `free` Passkeys: `pg_webauthn_algorithms()` also takes ES384 (-35, P-384 with SHA-384) and ES512 (-36, P-521 with SHA-512) and offers them first; the key check of `includes/webauthn/cose.php` learns both curves; stored ES256 passkeys keep working. No screen changes.

- CS3 (S) `free` Sealed values, the census: every place that seals with AES-256-CBC and no MAC, its stored form and its readers, sent to the architect; nothing changes.

- CS5: `cryptography-strengthening-own-side.md`, with what is the software's own to do and what is not.

- CS6 to CS8: `cryptography-strengthening-sealed.md`, sealed values moved to the authenticated form.

- CS4 (S) Close-out, by the architect, after CS8: lasting decisions to `platform/` and `core/`; the part below becomes a topic file.

## What only waits (no step)?
- Web Push and Sign in with Apple: P-256 is fixed by RFC 8291 and 8292 and by Apple; a notification carries nothing secret meanwhile.
- DKIM and the Fediverse key: RSA 2048, short-lived signatures; RSA is not on the reported lists.
- Outgoing TLS: nothing is pinned, the host's OpenSSL decides.
- The long-term value of the RFC 3161 stamps on signed forms: not read.

## Open questions (asked when the step is claimed)
- None.

Related: docs/memory/plans/release-signing-keys.md
