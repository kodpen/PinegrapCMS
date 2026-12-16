---
name: cryptography-strengthening-own-side
description: Plan cryptography-strengthening (owner 2026-12-16): what of post-quantum is the software's own to do and what is the server's or a standard's; step CS5, the key exchange line of System Status
---

## What is it for?
- Owner (2026-12-16): "yazılımın kendisi tarafında kuantum sonrası için adımlar atsak?", then "tamam, plana yaz".
- A quantum computer breaks asymmetric keys: signatures and key exchange. AES-256, SHA-256, HMAC and password hashing are not what it breaks.

## What is the software's own?
- The release signature: `release-signing-keys.md`.
- Values sealed at rest: AES-256 already, some without a MAC. CS3 lists them, then the architect writes the steps that move each to the GCM form. It is not post-quantum work, but it makes "stored values are sealed with AES-256 and checked" true in every place.
- Passkeys: CS2. An ML-DSA passkey needs an authenticator that makes one and a server that can verify it (`release-signing-keys-second-signature.md`, "What can a site's PHP verify?"): it waits, no step.

## What is not the software's?
- The connection: the web server, or the service in front of it, chooses the key exchange. The software can measure it and say so (CS5); it cannot change it.
- Web Push and Sign in with Apple: the curve is fixed by RFC 8291, RFC 8292 and Apple. DKIM and the Fediverse key: no post-quantum form is standardized. A payment provider's signatures are its own.

## How is the key exchange line put together? (CS5)
- System Status, beside the certificate's check: one line, "Post-quantum key exchange".
- Measured once a day in the run that reads the certificate (`pg_ops_certificate_end()`): the site connects to its own address offering the hybrid group X25519MLKEM768 alone.
- The handshake completes: pass, "This site's HTTPS offers post-quantum key exchange."
- It is refused: a quiet note, never a warning, a fail or an alert: "This site's HTTPS does not offer post-quantum key exchange yet. It is set on the web server or the service in front of it: ask your host."
- This server's curl or OpenSSL cannot offer the group, or the site cannot reach itself: "Cannot be tested from this server.", with its OpenSSL version.
- A pure function gives the line from the three outcomes. No setting, no table.
- The step first tries, on a host with OpenSSL 3.5 or later, that PHP's curl can offer one group alone. If it cannot, the step stops and tells the architect.

## The step (claim as `[plan:cryptography-strengthening] CS5 — post-quantum key exchange line`)
The plan's holder marks lines `free`; a line without the word waits.

- CS5 (S) `free` after CS1: the line above. Tests of the pure function, red first. Screen check: System Status with each of the three outcomes, dark and light.

## What may the product say, once these and the signature have landed?
- "Updates are verified with a post-quantum signature, stored values are sealed with AES-256, and the panel tells you whether your server's connections are ready."
- Never that the product as a whole is post-quantum: the connection is the server's.

Related: docs/memory/plans/cryptography-strengthening.md, docs/memory/plans/release-signing-keys.md
