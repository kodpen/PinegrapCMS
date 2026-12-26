---
name: settings-security-cards
description: Accounts and sign-in and Firewall and HTTPS (keys security, firewall): where the encryption key, blocked e-mail addresses and trusted proxies sit and which save writes them.
module: encryption_key
---

## What changed with the names?
- #3858: Security became "Accounts and sign-in", Firewall "Firewall and HTTPS". The keys `security` and `firewall` stay, so old links and `settings_security.php` / `settings_firewall.php` work as before.

## Where is the encryption key?
- The Encryption key row (`pgset-encryption`, post `ecommerce_reset_encryption_key`) came from Ecommerce › Payment Methods; `security.save.php` writes config.php, then, last in the save, `pg_reseal_run()` seals again what `pg_reseal_registry()` lists. It is always drawn now, not only with Enable Commerce and Credit/Debit Card on: two-step verification needs the key, and the MFA hint links the card.

## What does the card say before a key reset?
- `prep.php` counts the non-empty sealed values per area (`pg_encryption_key_reset_counts()` over `pg_encryption_key_reset_source()`, `includes/fn/encryption_key.php`): connect secrets, marketplace, e-document, Paraşüt, backup, product feed tokens, the Google secret, enabled two-step keys.
- Also the losses: personal calendar addresses (`personal_calendars`), active `api_apps` and `oauth_clients` with a secret, the production eBay application (`ebay_deletion`, at most 1), `api_devices` with a live refresh token (`devices`). A missing table or column counts as nothing.
- `pg_encryption_key_reset_split()` cuts them into two lists: "sealed again with the new key in the same save" (an area `pg_reseal_registry()` has an entry under) and "cannot be carried over" (HMACs of the key, the calendar addresses the re-seal leaves out, any area the registry lacks). Why the losses were added: `platform/encryption-key-reseal-hunt.md`.
- The box under the lists is there when the second list is not empty ("I understand these will have to be set up again") or when links already sent stop working ("I understand these will stop working", `platform/encryption-key-reset-links.md`); then `security.save.php` refuses a reset with `mark_error('ecommerce_reset_encryption_key_confirm')` until it is ticked. The check runs before `check_form_errors()`, so a refused save changes no key.

## What does the save say after a reset?
- A notice "The encryption key has been reset. Sealed again with the new key: <label>: <done>, …" from `pg_encryption_key_reset_summary()` over `pg_reseal_run()`'s areas (labels from `pg_encryption_key_reset_labels()`, which also names the registry-only areas `cards`, `gateway`, `subscriptions`, `translation`, `activitypub`, `workspace`, and `erp_signatures`, run after the registry).
- Values that did not open with the old key (skipped) are not mentioned. Values that opened but could not be sealed again come as a warning naming area and count. Both reach the screen and the settings modal through the liveform.

## Where are the blocked e-mail addresses?
- Blocked e-mail addresses (`banned_email_addresses`) sits in the Forms and spam row (`pgset-captcha`), out of Firewall › IP Lists; `security.save.php` writes it (same normalising, same column guard) and ends the matching members' sessions. `firewall.save.php` no longer touches it.

## Where are the trusted proxies?
- Trusted Proxies (`pgset-proxies`) is its own card after Firewall, no longer inside the Enable Firewall popover; `firewall.save.php` still writes `waf_trusted_proxies` in the firewall block, so nothing is saved there before the 2026.2.4 columns exist, as before.
