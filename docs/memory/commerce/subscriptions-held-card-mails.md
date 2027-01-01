---
name: subscriptions-held-card-mails
description: Which e-mails the card of a held renewal names before "The money arrived" and "No money was taken": profiles, live flows that mail at every run, and when it says nothing (#24114)
module: subscription_renewal_settle
---

## Which e-mails does the card of a held renewal name?
- On Subscriptions, before each move: the order's receipt, and the e-mail of a campaign profile that is on or of a live flow that mails at every run (`pg_event_flow_mails($event, true)`), in the same words. Both at once are named once.
- A flow that only may mail (a Condition, a Wait, sending hours, marketing): the card says nothing of it, neither its e-mail nor "The customer gets no e-mail.", as the shipment card does (`flow-mails-the-customer.md`).
- No profile and no live flow: "The customer gets no e-mail."
- Tried on a sandbox (2027-01-01): a straight flow, a paused one, a Wait, a Condition, the last try; the mails that went were the ones named.

## Which flow start belongs to which move?
- The event the move announces (`pg_subscription_webhook_event()`): "A subscription is renewed" for paid, "A subscription renewal fails" for not paid, the last try included.
- The last try ends the subscription. No flow start hears of that end ("A subscription is cancelled" is the cancel alone), so only the "Subscription Cancelled" profile is named there; a flow on the failure counts as one that may mail.
- Of the three profiles only "Subscription Renewed" turns into a flow; the other two stay profiles (`pg_profile_flow_moment_reason()`).

## And before a subscription is cancelled?
- On Subscriptions and on an assistant's card alike (`pg_subscription_cancel_shop_question()`): "the customer is e-mailed" only with a "Subscription Cancelled" profile on or a flow that mails at every run; else that no e-mail tells the customer, and of a flow that only may mail nothing (#24230). Before, both promised the e-mail always, and a new site has no such profile on.

## Why?
- The profiles alone were counted: with a flow in their place the card said that no e-mail goes, and one went.

Tests: `tests/subscription_renewal_settle_test.php`.
Related: docs/memory/commerce/subscriptions-held-settled-in-panel.md, docs/memory/commerce/flow-mails-the-customer.md
