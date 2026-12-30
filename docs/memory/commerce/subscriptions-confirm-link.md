---
name: subscriptions-confirm-link
description: The link a customer confirms a renewal at their bank with (Stripe, confirm_needed): how long it may be, where a longer one goes, what the Site Log says
module: subscriptions, subscription_renewal
---

## Where does the link go?
- `pg_subscription_renewal_plan()` hands it on whole, at any length: the failed payment e-mail (`^^subscription_confirm_url^^`) carries it, as it does not read it from the table.
- `subscription_events.detail` of the `confirm_needed` event keeps it for My Account ("Confirm the payment"), the subscriptions widget (`__subscription_confirm_url`) and the history on the Subscription screen, which shows it as text. Webhooks and the API do not answer it.

## How long may it be?
- At most 2,048 characters are kept (`pg_subscription_confirm_link_limit()`), and never more than the column holds: `pg_subscription_event_write()` reads the column's length when the link is longer than 255. The column is VARCHAR(2048) (step 11.0.462, #23723); before that step it held 255, which stays the bound on a database that has not run it.
- A longer one is stored empty, never cut: `INSERT IGNORE` cuts without a word and a cut link leads nowhere. The event is written and the renewal held all the same.
- Any other event's text is cut to 255.

## The customer sees no "Confirm the payment" in My Account: why?
- The link was too long to keep. The Site Log names the subscription, the link's length and the bound, never the link: whoever has it can open the payment. Before #23723 a link over 255 was dropped without a word, from the e-mail too, and the row ended after 7 days.
- Stripe's documentation gives no length for the address (read 2026-12-30). One in test mode was 295 characters long (2026-12-30), more than the column's earlier 255.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-mails.md, docs/memory/commerce/payment-driver-stripe.md
