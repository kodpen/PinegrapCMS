---
name: bug-hunt-areas-webauthn-parse
description: Bug hunt area webauthn-parse (2026-12-08): the passkey verifier in includes/webauthn/ read for CBOR, COSE keys, flags, counter, client data, signatures and hostile bytes; no fault found
---

## What was the area?
- `includes/webauthn/webauthn.php`, `cbor.php`, `cose.php` and `tests/webauthn_test.php`: the parsing and checks under every passkey ceremony. `includes/fn/passkeys.php` was read only for what it passes in (its own hunt: `bug-hunt-areas-passkeys.md`).

## What was fixed?
- Nothing: no fault a user meets was found. The 45 tests (2,132 assertions) pass.

## What was read clean?
- CBOR: lengths checked before every read; tags, indefinite lengths and unknown simple values refused; depth over 16 and more than 64 entries refused; a text key PHP would turn into an integer ("3", "-5", the largest int) refused, a larger one kept as text; duplicate keys refused; text must be UTF-8; bytes after the item refused.
- A fuzz of 300,000 random byte strings through `pg_webauthn_cbor_decode()`, `pg_webauthn_certificate_extensions()`, `pg_webauthn_der_oid()`, `pg_webauthn_basic_constraints_ca()` and `pg_webauthn_ecdsa_der_ok()` with warnings turned into errors (PHP 8.3): no warning, no error but the verifier's own.
- COSE: ES256 only on P-256 with 32-byte x and y; RS256 2048-8192 bits, odd exponent above 1; the key type is checked again on the loaded key; an off-curve point is refused by OpenSSL and its error queue emptied.
- Authenticator data: 37 bytes at least, 4 KB at most; credential ID 1-1023 bytes; key and extensions must each be a CBOR map; nothing may follow; attested data in a sign-in refused; backed up without backup eligible refused.
- Counter: must move forward unless both are 0; a stored value that is not a plain integer refuses.
- Client data: 16 KB, byte order mark dropped, type, challenge (base64url text) and origin compared exactly, `crossOrigin` other than false and any `topOrigin` refused; the signature is over the hash of the raw bytes.
- Signatures: the ECDSA DER shape is checked before OpenSSL; "packed" with x5c checks the signature, then the 8.2.1 certificate rules from the DER itself.

## What was left as it is?
- `pg_webauthn_base64url_decode()` takes any number of trailing `=`, though its comment speaks of one spelling per value: every caller compares decoded bytes, so no answer changes.
- Non-shortest CBOR lengths are accepted: authenticators write the shortest, and only a signed or compared value counts.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/webauthn-verifier.md, docs/memory/workflow/bug-hunt-areas-passkeys.md
