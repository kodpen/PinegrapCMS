---
name: connections-stripe-page
description: Stripe's page on Connections (#13058): fields in the Dashboard's order, Stripe's own labels, the six webhook events, API keys and Webhooks links for the keys' mode
module: payments, connections_screen
---

## In which order are Stripe's fields?
- Owner (2026-12-03): Webhook Address, Webhook Signing Secret, then Publishable Key and Secret Key, the walk through the Stripe Dashboard: the signing secret exists only once the webhook destination is made. Reason: the screen named fields in the code's order and under names the Dashboard does not show.
- The order is `pg_payment_stripe_fields()` (`includes/payments/stripe.php`); the Webhook Address is drawn above the form by `connections_driver_page()` (`connections.php`). Saving and `pg_payment_driver_keys_complete()` read fields by name, not position.

## What does the help beside a field say?
- Stripe's label and page first: "In Stripe: Signing secret, on the webhook destination's page.", "In Stripe: API keys › Publishable key.", "In Stripe: API keys › Secret key.", then the prefix line. Secret Key adds what an `rk_` key needs (`payment-stripe-restricted-key.md`). Stripe's labels stay in English in Turkish too (the Dashboard shows them so).

## What does the webhook help list?
- "In Stripe: Developers › Workbench › Webhooks › Add destination…", "Events to tick:" the six events, and "Open the form with the events ticked": `https://dashboard.stripe.com[/test]/workbench/webhooks/create?events=<the six, comma-separated>`.
- The steps name Stripe's buttons in their order (Continue, Webhook endpoint, Continue, Endpoint URL, Create destination). A last line, `existing` of the guide, says how a destination that misses an event is completed (Edit destination › All events › Save destination); before, only a new one was described. The panel does not check which events a destination has.
- What Stripe opens after Create destination was not seen, so no text says it (#23700).
- One list: `pg_payment_stripe_webhook_events()` (`payment_intent.succeeded`, `payment_intent.payment_failed`, `setup_intent.succeeded`, `charge.refunded`, `charge.dispute.created`, `refund.failed`). `notify()` returns ignored for any event not in it, and a test checks its `case` lines equal the list. Adding an event to `notify()` means adding it to the list.

## Which Dashboard links, in which mode?
- "In your Stripe account: API keys · Webhooks." `/test` in the address when the saved keys are test keys (`pg_payment_stripe_key_mode()`: `pk_`/`sk_`/`rk_` + `test_`/`live_`, publishable key first), none for live keys.
- No keys saved yet: the test links, with "Test mode pages; for live keys, the same pages without /test in the address." (a store starts on test keys).

## How does one driver give two links?
- Optional `pg_payment_<key>_guide($settings)`, read through `pg_payment_driver_guide()` (`includes/payments/driver.php`, checked by `pg_payment_driver_guide_normalize()`: https links only, dotted event names): note, portals, webhook steps, events, existing, link. A driver without it (PayPal, PayTR) keeps the definition's one `'portal'` line and the general webhook line.

## Which typed keys are refused?
- A key field may declare `pattern` (`pg_payment_fields_normalize()`); `pg_payment_settings_decide()` marks a newly typed value that does not match it: "{label} is not in the expected form.". A text value saved before is not checked while it is left as it was.
- Stripe: Publishable Key `pk_test_`/`pk_live_`, Secret Key `sk_`/`rk_` + mode, Webhook Signing Secret `whsec_`. Before (fixed in the payment-drivers bug hunt), a secret key pasted into Publishable Key was saved and printed on every checkout page.

## Turkish heading?
- "Stripe" was translated "Şerit" (tr) and "Streifen" (de); both now map to "Stripe" with `tools/tr_add.php --replace` (no tool removes a key).

Tests: `tests/payment_stripe_connection_guide_test.php`.

Related: commerce/payment-driver-stripe.md, ui/connections-payment-services-page.md
