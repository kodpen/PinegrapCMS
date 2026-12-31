---
name: api-subscription-webhooks
description: The subscription.* webhooks: which written event is announced as which, from where, once each, what the payload holds, and the skipped_date of a skip and its take back
---

## When is a subscription.* webhook sent?
- `pg_subscription_mail_send()` (`includes/fn/subscription_renewal.php`) is the place every event with a status or a charge passes (status writer, renewal run, a PSP's paid report); it calls `pg_subscription_announce()` when `event_id` > 0, before the mail decision, so a webhook delivered twice announces once. A skip has no mail and announces itself (`pg_subscription_skip_write()`), with `skipped_date` beside the payload.
- `pg_subscription_webhook_event()`: renewed → `subscription.renewed`; renewal_failed, confirm_needed → `subscription.failed` (status ended when the ladder ran out); status_paused → `.paused`; status_active from paused → `.resumed`; status_cancelled → `.cancelled`; skipped → `.skipped`; skip_taken_back → `.skip_taken_back`. Not announced: status_ended (the cancel or the last failure already was), status_active after a paid retry (the renewed event), price_notice, card_update_opened.
- Payload `pg_subscription_webhook_data()`: id, customer_id (null without a customer record), product_id, status, previous_status, kind, order_id (renewal order or null), amount, currency, payment_service (the driver's key), next_charge_at (UTC), retry_count, product_name (the code), order_number.
- `new_amount`, `new_amount_date` (Y-m-d): a price change told but not charged yet (`pg_subscription_price_pending()`), null for none and for a cancelled or ended row; `amount` stays the period's current one.
- The `Subscription` object names both too (`pg_subscription_price_pending_fields()`); each reader adds `price_pending` by `pg_subscription_rows_price_pending()`, one query a list.
- `next_charge_at` is `pg_subscription_operator_next_charge()`, the Subscriptions screen's rule: for `subscription.cancelled` the day it runs until, null when it was cancelled with a payment due (`retry_count` > 0), and for a paused or cancelled row whose day has passed.

Tests: `tests/api_customer_subscriptions_test.php`, `tests/webhook_event_payloads_test.php`.

Related: docs/memory/api/api-customer-subscriptions.md, docs/memory/api/api-webhook-events.md, docs/memory/commerce/subscriptions-skip.md
