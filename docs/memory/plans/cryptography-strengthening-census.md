---
name: cryptography-strengthening-census
description: Plan cryptography-strengthening, census of 2026-12-15: the curve, key size, cipher and hash each part of the code uses (release keys, certificates, passkeys, Web Push, DKIM, sealed values)
---

## Which asymmetric keys does the code use?
- Release packages: ECDSA P-256 keys `kp-2026a` and `kp-2026b` in `pg_vendor_release_keys()`; `pg_vendor_update_verify()` (`includes/fn/update.php`) calls `openssl_verify()` with a fixed `OPENSSL_ALGO_SHA256`. Twins in the root `download_assistant.php`: `da_release_keys()`, `da_signature_verify()`. Keys and fingerprints: `platform/vendor-api-release-keys.md`.
- Tests that pin the curve and the fingerprints: `tests/vendor_update_steps_test.php`, `tests/download_assistant_signature_test.php`.
- In the field (stated 2026-12-15): a beta of 2026.11.0 signed with these keys was handed out; no stable release carries them yet. A beta site so verifies only P-256 with SHA-256 until it takes a build that changes the list.
- Passkeys: `pg_webauthn_algorithms()` (`includes/webauthn/cose.php`) gives -7 (ES256, the key must be on prime256v1) and -257 (RS256); `alg` is stored per credential. The public key is only in the site's database. Sign-in with a passkey alone is `config.passkey_signin`, default off.
- Web Push: `includes/push.php` makes its pair on prime256v1 and signs VAPID as ES256; RFC 8291 and 8292 fix the curve.
- Sign in with Apple: `includes/fn/signin.php` signs the client secret as ES256 and refuses a key not on prime256v1; Apple fixes it.
- DKIM and the Fediverse key: `pg_dkim_key_pair()` (`includes/fn/mail.php`) makes RSA 2048; `pg_ap_keys()` uses the same; HTTP Signatures are rsa-sha256.
- eBay notifications (`includes/fn/ebay.php`): ECDSA with SHA-1 or SHA-256 under eBay's key; eBay's choice.

## What does the code read of a site's certificate?
- `pg_ops_certificate_end()` (`includes/fn/ops_alerts.php`, the site's own certificate, once a day) and `ws_scheduled_ssl_check()` (`includes/workspace/scheduled.php`, a scheduled check of any address) capture the leaf only (`capture_peer_cert`) and read its end date; no key type, no chain.
- The shipped CA store `data/cacert.pem` held 121 roots on 2026-12-15: 3 on P-256, 37 on P-384, 1 on P-521, 21 RSA 2048, 59 RSA 4096. It is renewed from the panel (`platform/ca-bundle-panel-update.md`).

## What does outgoing TLS fix?
- `pg_curl_tls()` sets verification and the CA store only; no protocol version, cipher or curve is pinned, so the host's OpenSSL and libcurl choose, and a host with OpenSSL 3.5 or later gets the hybrid post-quantum key exchange by itself.

## How are values sealed at rest?
- `encrypt_string_with_iv()` (`includes/fn/auth.php`): AES-256-CBC, key SHA-256 of `ENCRYPTION_KEY`, no MAC; opened by `pg_ssl_keys_open()` (`includes/authentication.php`), whose comment says a wrong key passes the padding check about once in 256 tries.
- Card numbers (`includes/fn/ecommerce.php`) and the personal calendar feed (`includes/workspace/personal_ical.php`): AES-256-CBC, no MAC.
- Gateway secrets (`includes/fn/payments.php`): AES-256-GCM, the `pgenc2` form.
- `generate_encryption_key()` (`includes/fn/forms.php`): 32 characters of 36 by `random_int()`, about 165 bits.

## What is already as it should be?
- Passwords: `pg_password_hash()` with `PASSWORD_DEFAULT`; MD5 rows are wrapped and upgraded at sign-in.
- HMAC is SHA-256; SHA-1 only where a protocol fixes it: TOTP (`includes/fn/mfa.php`), TURN credentials (`includes/workspace/calls_settings.php`), SMS webhook signatures (`includes/fn/sms_inbox.php`).
- The form token and other tokens come from `random_bytes()`.

## What was not read?
- The certificate chains of real sites, PHP's ML-DSA support (the reading ran on PHP 8.3 with OpenSSL 3.0.13, which has none; P-384 with SHA-384 signed and verified there), and the RFC 3161 stamps' long-term value.

Related: docs/memory/plans/cryptography-strengthening.md, docs/memory/platform/vendor-api-release-keys.md
