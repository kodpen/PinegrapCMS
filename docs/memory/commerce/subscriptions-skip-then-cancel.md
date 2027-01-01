---
name: subscriptions-skip-then-cancel
description: When a subscription cancelled while a skip stands ends: with the paid period, on the day left out; which function says it, who reads it, why next_charge_at is not written
module: subscription_skip
---

## When does a subscription cancelled while a skip stands end?
- Architect (2026-12-31): at the end of the paid period, which is the day left out; when that day has gone by, at the first run of `recurring_payment_job.php`. No money was taken for the period left out, and the sentence before the cancel says "the end of the period already paid": the behaviour follows the words.
- Without a skip, after a renewal or after the skip was taken back: on the next charge day, as before (`subscriptions-account.md`).

## Where is the day read?
- `pg_subscription_paid_until()` (`subscription_skip.php`), worked out from the latest `skipped` event; no column. Its readers are `pg_subscription_cancelled_is_over()` (the job, the question before the cancel, the notice after it) and `pg_subscription_operator_next_charge()` ("Runs until" in My Account and on the Subscriptions screen, the API, the webhooks, the cancel mail).
- Every query whose row reaches one of the two carries `pg_subscription_skip_facts_sql()`, `created_at` and `period`: a row read without them knows no skip and is read as running to its next charge day.
- The cancel leaves `next_charge_at` as it is, so the history and the notes of a charge left open (`subscription_renewal_left.php`) still find the date they were written with.

## Can the cancel be taken back?
- No: `pg_subscription_transition_allowed()` moves a cancelled subscription to `ended` alone. Nor can the skip be taken back after the cancel.

Tests: `tests/subscription_skip_cancel_test.php`.

Related: docs/memory/commerce/subscriptions-skip.md, docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscription-folder-access.md
