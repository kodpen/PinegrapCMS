---
name: subscriptions-provider-keys
description: A due renewal whose payment service has no keys on this site waits as it is (no try, no customer mail); the staff alert names the service, and one period is charged once the keys are back
module: subscription_renewal
---

## What happens to a renewal whose payment service has no keys?
- The row waits as it is, as one whose stored card does not open (`subscriptions-unreadable-card.md`): status, tries and `next_charge_at` stay, no event, no customer mail, the subscription does not end (#19409).
- The next run after the keys are entered again charges one period; the missed ones are skipped (`pg_subscription_renewal_next_at()`).

Related: docs/memory/commerce/subscriptions-unreadable-card.md, docs/memory/commerce/subscriptions-renewal.md
