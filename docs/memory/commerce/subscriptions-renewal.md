---
name: subscriptions-renewal
description: Renewals of store-run subscriptions (PR #3290, decided in #3183): job branch, per-row lock, renewal order, next date, 1/3/7 ladder, held rows and Stripe's paid report
module: subscription_renewal
---

## Where does it run?
- `recurring_payment_job.php` calls `pg_subscription_renewals_run(time())` first, before the legacy PayPal Payments Pro branch (its `exit()` cannot hold renewals up). Module `includes/fn/subscription_renewal.php`.
- Due: `status` active or past_due and `next_charge_at` above 0 and not after today's last second (`pg_subscription_renewal_day_end()`: the whole day, `subscriber-card-expires-hunt.md`), oldest first, batches of 25, at most 200 a run; the job runs daily. `next_charge_at` 0 = held, never due.

## How is a double charge kept out?
- `pg_subscription_renewal_run_row()`: `GET_LOCK('pg_subscription_renewal_<id>', 0)`, the row read again and charged only while due; the update is conditional on the status and `next_charge_at` read. The row moves before the order is written, so a run dying there leaves it not due. A run cut short before the update keeps `next_charge_at`: Stripe's key repeats the attempt.
- DB and service calls go through `$io`.

## What does each answer do?
- `pg_subscription_renewal_outcome()`: paid, pending, confirm (redirect with a link), unclear, failed; `pg_subscription_renewal_plan()` (pure): columns and event.
- paid: `next_charge_at` = the next date of the series (first charge, then period after period; `pg_subscription_renewal_next_at()`, later lines: `subscriptions-later-start.md`): late runs and paid retries keep it, a long hold skips missed periods; dates count from the first charge, so a skipped clock hour never shifts them (#7182).
- Then `retry_count` 0, past_due → active, event `renewed` with `order_id` and amount; a new `card_ref` in the answer is sealed again with `card_last4`.
- failed: `retry_count` + 1, retry 1/3/7 days later (`pg_subscription_retry_at()`), active → past_due; after the third retry fails: `ended`, `next_charge_at` 0. Event `renewal_failed` (service's words). Unpaid memberships lapse through `membership_job.php`.
- confirm (Stripe `authentication_required`): past_due, held (`next_charge_at` 0, no ladder charge while the customer may still confirm), event `confirm_needed` with the link ('' over 255).
- pending / unclear: held, status unchanged, event `renewal_pending` / `renewal_unclear`.
- A held row is settled by Stripe's `payment_intent.succeeded` with metadata `subscription_id` (`raw.subscription_id`): `pg_payment_callback_renewal()` → `pg_subscription_renewal_confirmed()`: same lock (10 s; busy → 503, Stripe resends), only a held row of that driver with the same amount, then the paid path; event `renewed` with the pi id as `remote_event_id`. Not held: `subscriptions-completion-paths.md`; failed or no outcome in 7 days: `subscriptions-held-renewal.md`.
- First order or its line gone: not charged, a ladder step as for a refusal.

## What is the renewal order?
- `pg_subscription_renewal_order_write()`: an `incomplete` online order copying the first order's customer, billing and currency (new `reference_code`), its recipient, one line with its payment schedule, and its tax making up the amount (`subscriptions-renewal-tax-rate.md`); then `pg_order_complete()` with the checkout page's receipt and `pg_erp_auto_invoice()`.
- Stock, membership, folder access, receipt, webhooks, invoice as for any order; no shipping or discount; commission: `subscriptions-affiliate-commission.md`. Marked only through `subscription_events.order_id`.
- `charge_renewal` gets the first order as `order` (iyzico's buyer and address).

## Which mails?
- Renewed, failed (incl. the confirmation link) and cancelled, once per event: `subscriptions-mails.md`.

## Tested?
- `tests/subscriptions_renewal_test.php` (pure rules; stand-in io: lock, one charge), `tests/subscription_series_dst_test.php`. No DB or live run.
- `tests/payment_stripe_webhook_test.php`: Stripe's paid report.

Related: commerce/subscriptions-held-renewal.md, commerce/subscriptions.md, commerce/subscriptions-stripe.md, commerce/subscriptions-decisions.md
