---
name: subscription-folder-access
description: A folder sold without days by a subscription the store charges closes when it ends, unless all was paid or something else bought gives it; days run out on their own
module: subscription_folder_access
---

## What happens to a subscription's folder access when it ends?
- A product with "Grant Private Access to Customer" and a blank "Access duration" gives its folder while the subscription runs. The write that moves the row to `ended` calls `pg_subscription_folder_access_end()`, which closes the folders of its line and its renewal orders with `pg_order_folder_access_profile_ended()` (`order-cancel-folder-access.md`): rights 0, unless another bought line gives the folder; then it ends with that one.
- Owner (2026-12-28): the counterpart of the legacy profile's rule, in 2026.11.0: the move to `ended` closes it; no job reads ended rows. Two exceptions, both the owner's of 2027-01-01: a change of product and a skipped delivery.
- Owner (2027-01-01): a skipped delivery ends the access on the day left out, until the next payment: `subscription-skipped-month-closes.md`.
- Owner (2027-01-01): a product changed for another closes its folder too, at the first charge with the new one: until then the period is paid. Not when something else bought or the new product gives the folder. `subscription-change-closes-folder.md`.

## Which writes end a subscription?
- `pg_subscription_set_status()`: a cancelled one whose paid period is over, an end at once by the store.
- `pg_subscription_renewal_save()`: the last failed charge of the ladder, a hold without an outcome.
- A new writer of `ended` calls the function too. The erasure of a person (`_pg_privacy_erase_apply_subscriptions()`) does not: it deletes the access rows itself.

## What closes nothing?
- An end because every payment on the receipt was made (`pg_subscription_folder_access_over()`): the buyer paid for all of it. The legacy PayPal profile that expires after its last payment does close the folder when the product's own switches say so.
- A pause, a failed charge still on the ladder, a cancelled one whose paid period runs; none of them while a skipped period lasts.
- A product with days: each paid order added its days, and they run out on their own.
- Edit rights, the store-wide private folder, units returned or cancelled orders (they were taken back already).

## What does an ended subscription's line count for afterwards?
- Nothing, whenever it ended, unless every payment was made (that line goes on counting): `pg_subscription_folder_access_ended_lines()` leaves it out of what the buyer still holds (`pg_order_folder_access_bought_lines()`), of a restored order, and of a pre-order or an unpaid order that would open later.
- An order that completes opens the folder again, as any purchase: a new subscription, or a late payment recorded as an order.

## What does the product screen say?
- Beside a blank "Access duration", with "Recurring Payment" on: the access ends with the subscription and a skipped period has none, the days are for an earlier or later end. With PayPal Payments Pro the product's own switch decides, so the text stays "leave blank for no expiration" there.

## Tests?
- `tests/subscription_folder_access_test.php` (each road over SQLite), `tests/order_access_paid_test.php`.
