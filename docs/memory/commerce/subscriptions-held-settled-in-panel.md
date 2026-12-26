---
name: subscriptions-held-settled-in-panel
description: How staff settle a held subscription renewal on the Subscriptions screen: the service is asked first, then "The money arrived" or "No money was taken", who may, and what a later message does
module: subscription_renewal_settle
---

## How is a held renewal settled in the panel?
- On its page in Subscriptions (`view_subscriptions.php?id=`), the card "Renewal payment not settled" says the state in words, the day it was asked for, the day it ends and the charge's reference. The list says "Renewal payment not settled" under the status.
- "Check with the payment service" runs the daily run's own question for that row (`pg_subscription_renewal_ask_row()`): paid, refused (days 1, 3, 7), no such charge (charged again), as `subscriptions-renewal-not-sent.md` says. A row that already waits for the customer's confirmation is not mailed again.
- "The money arrived" and "No money was taken" show, and their posts are taken, only after a check without a clear answer about this charge (event `staff_check_unclear`, no newer one), or for a driver without `renewal_result`. "Still working on it" and "no such charge" within 35 minutes are clear answers: no hand.
- Architect (2026-12-24): these terms extend the owner's rule of 2026-11-24 (`subscriptions-held-renewal.md`); the 7 days stay.

## What does "The money arrived" check?
- The payment's number at the service, looked up by the driver (`renewal_payment`, `pg_payment_<key>_renewal_payment()`): customer, currency, amount, paid, not given back; the refusal names what does not fit (`raw.misfit`). Without an answer nothing is written. A driver without the operation: the person's word.
- Stripe: a `pi_…` of the subscription's Customer; one charged by hand on Stripe's screen (no metadata) fits, one that names another subscription or an order does not. iyzico: the payment id, basket `subscription-<id>`.
- A number an order (`orders.transaction_id`) or an event (`remote_event_id`) holds is refused.

## How is a charge written once?
- Both moves write through `pg_subscription_renewal_confirmed()` and `pg_subscription_renewal_held_failed()`: the renewal's lock, the row read again inside it, still held by the same event.
- The event `staff_paid` is written first with `remote_event_id` `staff:<number>` (unique key): two renewals cannot take one number. It is taken back when nothing was written.
- A paid message after "The money arrived" writes nothing and is no alert; after "No money was taken" it is the `unrecorded` alert.

## Who may, and where is it said?
- Whoever may refund an order: `pg_subscription_settle_allowed()`, the rule of `validate_ecommerce_access()`, asked at the card and at the post. Today it is also the screen's own gate, so nobody sees the card without the buttons.
- History: `staff_check`, `staff_check_unclear`, `staff_paid`, `staff_unpaid`, detail `operator: <name> (#<id>); <number or reference>`; My Account has no words for them. Site Log: the person, the button and the number.
- The alert `renewals_waiting` about one subscription opens its page, about several the list.
- Not in the API or MCP (`api/api-panel-coverage.md`).

Tests: `tests/subscription_renewal_settle_test.php`. Sandbox with a stand-in for Stripe and iyzico; no run against the real services.
Related: docs/memory/commerce/subscriptions-held-renewal.md, docs/memory/commerce/subscriptions-renewal-not-sent.md, docs/memory/commerce/subscriptions-operator-screen.md
