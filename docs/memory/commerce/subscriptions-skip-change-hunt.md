---
name: subscriptions-skip-change-hunt
description: The bug hunt of skipping or changing a subscription (2026-12-31), one and all of a product: what was fixed, what read clean, what was left
module: subscription_bulk, subscription_change_account, subscriptions_operator
---

## Which area was hunted?
- Skip and take back, and change of product or quantity: in My Account, on `edit_subscription.php`, and for all subscriptions of a product on `edit_subscriptions.php`, with what the next renewal charges, sends and writes (#23813).

## What was fixed?
- "Skip or change for a product" said a change can be made on subscriptions it never can: those in another currency, or with another number of payments than the new product. 8 of 9 were promised, 6 changed (`subscriptions-bulk.md`).
- It said "The customer is e-mailed." when only the price change profile was on, though an equal or lower amount mails nobody then.
- It said "On the others:" also when the move is made on all.
- The run's list showed the token of an erased person as the customer, and `edit_subscription.php` an empty customer for an order without a name: both use `pg_subscription_operator_customer_text()` now (name, username, e-mail or "Erased", number).
- The change form opened with "That product cannot be chosen for this subscription." before anything was chosen, when the current product's form asks for a file (`subscriptions-change.md`).

## What read clean?
- On a sandbox with a stand-in for the charge, up to four renewals each: shop and customer skips and take backs, a dearer change during a skip and before one, a rise told less than 14 days ahead, a paused row changed and resumed, three payments in all, an EUR row. Each was charged the amount and day the screens named, and the order held the new goods. (confirmed 1, 2026-12-31)
- A run cut after three lines and continued: one `changed` event a subscription.
- My Account's skip, take back, amount and save, with their messages; a quantity of 0; 1,440 and 390 px without a sideways scroll.
- Read only: the lock and the write in one transaction, the owner's check, the API's change and its `state`, the assistant's move, the mail fields.

## What was left?
- `test_subscription_bulk_sweep_keeps_a_month` sweeps the real `data/subscription_runs`: the unit tests remove the kept runs of the machine they run on.
- Not tried: a real card payment, a sent e-mail. The API and the assistant over HTTP: `subscriptions-api-change-hunt.md`.

Related: docs/memory/commerce/subscriptions-bulk.md, docs/memory/commerce/subscriptions-skip.md, docs/memory/commerce/subscriptions-change.md
