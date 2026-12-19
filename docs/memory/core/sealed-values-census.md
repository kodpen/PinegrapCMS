---
name: sealed-values-census
description: Values sealed at rest with the site's encryption key: each sealed form, its cipher and MAC, how readers tell a wrong key, copies Reset Encryption Key misses
---

## Which sealed forms are there?
- The authenticated form (`pgenc2:`, AES-256-GCM) and its pair: `sealed-authenticated-form.md`.
- `iv`: `encrypt_string_with_iv()` (`includes/fn/auth.php`) writes the authenticated form (how its two parts are stored: `sealed-authenticated-form.md`). Older values: AES-256-CBC, key SHA-256 of the key, 16-byte IV, no MAC, `<base64 cipher>:<base64 iv>`. Opened by `decode_ssl_keys()` ('' on failure) or `pg_ssl_keys_open()` (null).
- `connect`: `pg_connect_seal()` (`includes/fn/connect.php`): JSON through the `iv` form; opened by `pg_connect_unseal()`, which gives an empty array on failure.
- `card`: `encrypt_credit_card_number()` (`includes/fn/ecommerce.php`) writes the authenticated form through the pair (key of at most 32 characters). `decrypt_credit_card_number()` ('' on failure) still reads `pgc1:` (base64 of IV and cipher, AES-256-CBC, key SHA-256 of the key, no MAC) and, only where the mcrypt extension is loaded, a value with neither prefix (legacy Rijndael-256 CBC). Every order screen opens through it, so each reads all three.
- `ical`: `ws_personal_ical_seal_with()` (`includes/workspace/personal_ical.php`): JSON through the pair; `ws_personal_ical_unseal_with()` still reads its older CBC value.
- `gateway`: `pg_gateway_secret_seal()` / `_open()` call the pair; `pg_gateway_secret_open()` still reads `pgenc1:` (AES-256-CBC, no MAC), and a save seals it again (`commerce/payment-gateway-secrets.md`).

## Where is each form stored?
- Every file that seals or opens, by form and place: `sealed-values-places.md`. `tests/sealed_values_census_test.php` fails when a file that calls a sealing or opening function is not named there.
- The stored places Reset Encryption Key seals again are the entries of `pg_reseal_registry()` (`includes/fn/reseal.php`); kinds `card`, `gateway`, `iv`, `connect`. ERP signature HMACs: `platform/encryption-key-reseal-erp-signatures.md`.

## How does a reader tell a value sealed with another key?
- A `pgenc2:` value fails its tag. Only the older CBC values below still open to bytes about once in 256 tries with a wrong key.
- Checked by shape after opening (an older value's only check): `connect` and the `iv` entries marked `json` (JSON must decode), `card` (`is_numeric()`; the screens tell a sealed number by a length over 16, which the new form keeps), the event tickets key (64 hex characters), `ical` (JSON).
- Not checked: the plain `iv` strings: the MFA secrets, the Google client secret, the translation key, the calls relay secret, the voice keys, the flow web secrets, a model agent's key and door secret, `ws_claude_token`, the calendar feed and prototype link tokens, the subscriptions' `card_ref`.

## Which sealed copies does the reset run not reach?
- `ws_holiday_feeds.url` (`ical`): left out on purpose; after a key change the address is added again (`ws_personal_ical_open()`). The key card lists the count among the losses (area `personal_calendars`).
- `erp_edoc_providers.settings`, its `session_enc` (`iv`): a provider session that expires by itself.
- `mail_outbox.properties`, `smtp.secret` (`connect`): a queued message's copy of its mailbox password; a message queued before a reset fails to sign in.
- The sign-up form's card number in the PHP session (`liveform.class.php`, `card`) and the Connections screen's `cloudflare_checked` field (`connect`, posted back with a time): never stored in the database.

## What is still to move?
- Every writer and Reset Encryption Key write the new form. What nobody saves again is moved by the daily re-seal (`sealed-values-daily-reseal.md`); the copies above, outside the registry, stay in their older form.

Related: docs/memory/core/sealed-authenticated-form.md, docs/memory/core/sealed-values-places.md, docs/memory/core/security-helpers-and-secret-storage.md, docs/memory/plans/cryptography-strengthening-census.md
