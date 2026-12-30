---
name: subscriptions-bulk
description: Skip one delivery or change the product for all subscriptions of a product (#20546): the screen, the run in pieces, how it is taken up again, what a refused subscription says
---

## Where is it and who opens it?
- `edit_subscriptions.php`, opened from the Subscriptions screen; the gate is the one of `edit_subscription.php`. Module `includes/fn/subscription_bulk.php`.
- It has two moves: skip the next delivery (`subscriptions-skip.md`), and change the product. No typed price, no other period, no second skip.

## Which rules does a subscription go through?
- The single action's own: `pg_subscription_operator_action()` for a skip, `pg_subscription_change_shop_plan()` and `pg_subscription_change_posted()` for a change. Checks, prices, locks and mails are those; the run only hands over one subscription after the other.
- A refused one is kept with the words of the refusal and stops no other.
