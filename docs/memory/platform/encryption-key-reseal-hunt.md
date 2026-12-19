---
name: encryption-key-reseal-hunt
description: Bug hunt of Reset Encryption Key and its re-seal (2026-12-19, #16946): what was fixed, what read clean, what was left as an issue
module: encryption_key
---

## What did the hunt fix?
- The card's "cannot be carried over" list missed API application and OAuth client secrets (HMACs of the key, `api_secret_hash()`), the eBay account deletion verification token (`pg_ebay_deletion_token()`) and the personal calendar addresses: a site with only those was reset without the confirmation box (`ui/settings-security-cards.md`).
- Two resets at once (a save sent twice) wrote a third key over the first run's: a named lock and a check of the key in config.php now stop the second (`encryption-key-config-write.md`).
- A registry read that failed was only logged; it now counts as a failure of its area and reaches the save's warning (`encryption-key-reseal-registry.md`).

## What read clean?
- `pg_reseal_registry()` against every call of `encrypt_string_with_iv()`, `pg_connect_seal()`, `pg_sealed_value_seal()` and `pg_gateway_secret_seal()`: every stored place has an entry except the three the census leaves out on purpose (`core/sealed-values-census.md`).
- `pg_reseal_value()` for each kind: a `pgenc2:` value under the new key fails with the old one and is skipped; the Google secret's own IV column takes both shapes; JSON `fields` entries keep their flags; `pg_reseal_row()`'s re-read on a lost write.
- `pg_encryption_key_config_content()`, `pg_write_config_file()` (temp file, rename, OPcache dropped), the save's order (config.php first, re-seal last), the token check and the Manager gate of the settings screen, the error log (table and column only, never a value).

## What was left?
- ERP signatures: `erp_signature_seal()` is an HMAC of the key and is not re-sealed, so after a reset every signed quote's PDF drops its signature silently (issue #16945).
- A first-form gateway secret too long for the new form goes plain on a reset (documented in `commerce/payment-gateway-secrets.md`) and is counted as sealed again in the notice.
- Links mailed with an HMAC of the key (support requests, form subscriptions, bookings) stop working after a reset; not listed on the card.
