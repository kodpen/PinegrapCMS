---
name: subscriptions-renewal-not-sent
description: A renewal that never reached the payment service waits (no try, no customer mail); one sent without an answer is asked about before anything else; what each driver answers
module: subscription_renewal, payments
---

## Which three answers does a driver give for a renewal that was not paid?
- Sent and refused, sent and unclear, not sent. A driver that does not say which counts as unclear, never as not sent and never as the customer's failure.

## What happens to a renewal that was never sent?
- It waits as one whose keys are missing (`subscriptions-provider-keys.md`): no try counted, no customer mail, no end, the due dates unchanged. The staff alert names the service, from the second failed day on.

## What happens to one that was sent and got no answer?
- It is held (`subscriptions-held-renewal.md`), and the service is asked about that very charge before anything else; no second charge while it is unclear.

## Whose renewal message is taken?
- A renewal message is taken only for the subscription it belongs to.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-held-renewal.md, docs/memory/commerce/subscriptions-provider-keys.md
