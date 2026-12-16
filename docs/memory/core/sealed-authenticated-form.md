---
name: sealed-authenticated-form
description: The one authenticated form every value sealed with the site's key is written in (pgenc2:, AES-256-GCM): its pair of functions, its key, how readers tell it, its length
---

## What is the authenticated form?
- `pg_sealed_value_seal()` / `pg_sealed_value_open()` (`includes/authentication.php`, as `get_file.php` opens values too): `pgenc2:` + base64 of a 12-byte IV, the 16-byte GCM tag and the cipher (AES-256-GCM), key `pg_sealed_value_key()` (HMAC-SHA-256 of the site's key, label `pinegrap-gateway-secret-v2`). A wrong key or a changed byte gives null, never bytes. Since plan step CS6 `iv`, `connect`, `ical` and `gateway` write it; since CS7 `card` too.
- A new secret is sealed with `encrypt_string_with_iv()`, `pg_connect_seal()`, `encrypt_credit_card_number()` or `pg_sealed_value_seal()`, never an `openssl_encrypt()` of its own.

## How do the iv callers store it?
- `encrypt_string_with_iv()` returns `['pgenc2', '<base64>']`, so the callers' stored `<first>:<second>` is the whole value, and their readers, which split at the first colon, hand both parts to `decode_ssl_keys()` / `pg_ssl_keys_open()` unchanged.
- The Google sign-in secret: a save and the reset run store the whole value in `oauth_google_client_secret` and leave `oauth_google_secret_iv` empty (kept for older values).
- `subscriptions.card_ref`'s shape check (`pg_subscription_card_ref_is_sealed()`) takes both forms.

## How do readers tell it from an older value?
- By the prefix: `pgenc2:` is opened with its tag; anything else by the place's older reader (AES-256-CBC, no MAC). A failed tag is the opener's own failure value ('' , null or an empty array), never bytes.
- Nothing is rewritten on upgrade: a value moves when it is saved again, on Reset Encryption Key, or by the general job's daily re-seal (`sealed-values-daily-reseal.md`).

## How long is it?
- `7 + 4 × ceil((28 + plain bytes) / 3)` characters; at most some twenty more than the older `iv` shape. `tests/sealed_values_form_test.php` checks every `table.column` of `sealed-values-places.md` against the install baseline; a fixed-width column names its longest plain value there. A column too narrow is asked, never widened by a step.
- A card number of 19 digits is 71 characters, inside `orders.card_number`'s 100; still over 16, the length the order screens tell a sealed number by.

Related: docs/memory/core/sealed-values-census.md, docs/memory/commerce/payment-gateway-secrets.md
