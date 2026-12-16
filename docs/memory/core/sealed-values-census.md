---
name: sealed-values-census
description: Values sealed at rest with the site's encryption key: each sealed form, its cipher and MAC, how readers tell a wrong key, copies Reset Encryption Key misses
---

## Which sealed forms are there?
- `iv`: `encrypt_string_with_iv()` (`includes/fn/auth.php`): AES-256-CBC, key SHA-256 of `ENCRYPTION_KEY` (or the key passed), a random 16-byte IV, no MAC. Stored as `<base64 cipher>:<base64 iv>`; the Google sign-in secret keeps its IV in its own column (`oauth_google_secret_iv`). Opened by `decode_ssl_keys()` ('' on failure) or `pg_ssl_keys_open()` (null) in `includes/authentication.php`.
- `connect`: `pg_connect_seal()` (`includes/fn/connect.php`): JSON through the `iv` form, same cipher, no MAC; opened by `pg_connect_unseal()`, which gives an empty array when the JSON does not decode.
- `card`: `encrypt_credit_card_number()` (`includes/fn/ecommerce.php`): `pgc1:` + base64 of IV and cipher, AES-256-CBC, key SHA-256 of a key of at most 32 characters, no MAC. A value without the prefix is read by the legacy mcrypt Rijndael-256 CBC reader, only where the mcrypt extension is loaded.
- `ical`: `ws_personal_ical_seal_with()` (`includes/workspace/personal_ical.php`): the `iv` form's cipher written again in its own code, JSON inside, no MAC.
- `gateway`: `pg_gateway_secret_seal()` writes `pgenc2:` (AES-256-GCM, a 16-byte tag); `pg_gateway_secret_open()` still reads `pgenc1:` (AES-256-CBC, no MAC), and a save seals it again as `pgenc2` (`commerce/payment-gateway-secrets.md`).

## Where is each form stored?
- Every file that seals or opens, by form and place: `sealed-values-places.md`. `tests/sealed_values_census_test.php` fails when a file that calls a sealing or opening function is not named there.
- The stored places Reset Encryption Key seals again are the entries of `pg_reseal_registry()` (`includes/fn/reseal.php`); the kinds there are `card`, `gateway`, `iv` and `connect`.

## How does a reader tell a value sealed with another key?
- Without a MAC a wrong key passes the CBC padding check about once in 256 tries and gives bytes, not a failure.
- Checked by shape after opening: `connect` and the `iv` entries marked `json` (JSON must decode), `card` (`is_numeric()`), the event tickets key (64 hex characters), `ical` (JSON).
- Not checked: the plain `iv` strings: the MFA secrets, the Google client secret, the translation key, the calls relay secret, the voice keys, the flow web secrets, a model agent's key and door secret, `ws_claude_token`, the calendar feed and prototype link tokens, the subscriptions' `card_ref`.

## Which sealed copies does the reset run not reach?
- `ws_holiday_feeds.url` (`ical`): left out on purpose; after a key change the address is added again (`ws_personal_ical_open()`).
- `erp_edoc_providers.settings`, its `session_enc` (`iv`): a provider session that expires by itself.
- `mail_outbox.properties`, `smtp.secret` (`connect`): a queued message's copy of its mailbox password; a message queued before a reset fails to sign in.
- The sign-up form's card number in the PHP session (`liveform.class.php`, `card`) and the Connections screen's `cloudflare_checked` field (`connect`, posted back with a time): never stored in the database.

## What comes after the census?
- Architect: the steps that move each form to an authenticated one. Nothing was changed by the census (plan `cryptography-strengthening`, CS3).
- A move has a model already: `gateway` reads both forms and seals in the new one on save; the reset run (`pg_reseal_registry()`) is the place that can seal every listed value again at once.

Related: docs/memory/core/sealed-values-places.md, docs/memory/core/security-helpers-and-secret-storage.md, docs/memory/plans/cryptography-strengthening-census.md
