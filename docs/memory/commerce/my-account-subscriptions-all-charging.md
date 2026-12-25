---
name: my-account-subscriptions-all-charging
description: My Account lists every subscription that can still charge the customer, first and uncut; the 50 counts the cancelled and ended ones alone; where the states come from, and the reads in one set
module: subscriptions_account
---

## Which subscriptions does My Account list?
- Every one that can still charge the customer, first, newest first: running (also one that starts later), past due, paused, held for a payment's outcome. None is cut, however many there are.
- Then the newest 50 (`PG_SUBSCRIPTION_CUSTOMER_LIMIT`) of the others, cancelled and ended. A cancelled one is charged no more, also while it runs until its paid day.
- Before, the list was the newest 50 whatever their state: one that still charged and stood behind 50 newer ones could not be paused or cancelled there.

## Where do the states come from?
- `pg_subscription_renewal_charging_statuses()` (`includes/fn/subscription_renewal.php`) asks `pg_subscription_renewal_is_due()`, the function that decides a renewal, for each stored status, and adds those `pg_subscription_transition_allowed()` lets move back to one. No list of its own: a status added later is asked too.
