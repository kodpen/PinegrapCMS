---
name: personal-data-hunt
description: Bug hunt of the personal data export and erasure (2026-12-17): store subscriptions were neither erased nor exported; what read clean, what was left
module: privacy
---

## What was the area?
- `includes/fn/privacy.php` (erase table list, scope, steps), `privacy_export.php` (sections), `privacy_inventory.php`, `privacy_request_form.php` (proof link), `privacy_request_link.php` and `privacy_download.php` (download link), `privacy_erase.php`, `privacy_export.php` (panel), the tables made by the migrations against the erase list.

## What did it fix?
- The erasure missed the store's `subscriptions`: an active subscription kept its sealed card, its last four digits and the account id after the person was erased, and the renewal job went on charging the card. Entry `subscriptions` (by `user_ids` or `order_ids`, before `orders` and `user`) runs `_pg_privacy_erase_apply_subscriptions()`.
- The step, per row under the renewal lock `pg_subscription_renewal_<id>` (10 s): asks the driver's `subscription_cancel` to forget the card once per driver and card (`pg_privacy_erase_subscription_card()`, pure; the opened card is compared), a failure only logged; sets `status` ended, `next_charge_at` 0, `ended_at` once; event `status_ended` "Personal data erased". No `pg_subscription_set_status()`: it mails the person being erased.
- The row is read inside the lock: a renewal that held it may have replaced the card. The sealed text of one card differs per row, so comparing it asked iyzico twice and logged a card as not forgotten that was (PR #22469).
- Then `card_ref`, `card_last4` and `user_id` are cleared; the row stays with the orders it made. Inventory line "Subscriptions charged from a stored card" (contract, until erased).
- The export had no section: `subscriptions` "Subscriptions", after `gift_cards`, read by `pg_privacy_export_subscriptions_sql()` (pure; named columns, never `card_ref`).
- Nor for the private folders the person's accounts open (#23040): `private_access` "Private Content Access", after `subscriptions`, read by `pg_privacy_export_access_sql()`: the folder's name, `view` or `edit`, `last_day` ('' = no end).
- Tests: `tests/privacy_erase_subscriptions_test.php`; pins in `privacy_erase_test.php`, `privacy_export_test.php`.

## What read clean?
- Proof link of a public request: HMAC over id, time and address, 48 hours, 5 minutes of clock skew, proven only by the POST and only from `unproven`; an erased row's address is a token, so its link is invalid.
- Download link: signature over id, file part and end, end at most 7 days ahead, kind and status checked, an erased address refused, file in `data/`, `no-store`.
- A failed erase write: `db()` stops the request (`output_error()`), no audit line is written, and a second run finds the rest, as orders, contact and account run last.
- Panel export and erase: manager gate, form token, `no-store` download.

## What was left?
- `erp_signatures` (a quote signed on screen: signer name, IP, user agent, drawing) is kept and not anonymised: its seal is an HMAC over the record, so changing it is a decision, not a fix.
- Account deletion (`delete_users.php`) does not end subscriptions either: outside this area.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/personal-data-export.md, docs/memory/commerce/subscriptions.md
