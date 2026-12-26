---
name: order-line-proofs-reminder
description: The reminder of a proof the buyer has not answered: when the general job sends it, how many a run, what it never sends for, and the card "Proofs" of Site Settings with its two numbers
module: order_proofs_reminder
---

## When does a buyer get a reminder?
- `pg_order_proof_reminders_run()`, part `order_proof_reminders` of `job.php`, just before the mail queue: a version that is `sent`, on a line that still waits (`pg_order_proof_line_waits_sql()`, the rule `waits` of `pg_order_proofs_of_orders()` reads), the days set after it was sent, then after the last reminder, until the number set is reached.
- An answer, a new version, a line sent or given back and a cancelled order end it. A new version counts from none.
- Between 09:00 and 20:00 site time only. In the order's language, to `pg_order_mail_address()`, by the signed link.

## Why does a reminder never go twice?
- `pg_order_proof_reminder_claim()` counts it first (`reminders`, `reminded_at`, `updated_at`), with the count it read in the WHERE: of two runs one writes the row. A mail that could not be handed over stays counted.

## What if a site has many old open proofs?
- A run sends at most 25 (`PG_ORDER_PROOF_REMINDERS_A_RUN`), the oldest version first; the rest go in the next runs.
- Orders without an address are passed over and not counted; the run reads on past them, 200 rows at a time.

## Who gets none, without an error?
- A shop switched off and a site in maintenance (`pg_cron_waits('order_proof_reminder')`), a site without an encryption key of its own (no link can be signed) or without a sender, an order without an address. None is counted, so the reminder goes once the reason is gone.

## Where are the two numbers?
- Site Settings › Commerce, card "Proofs" (`pgset-proofs`): "Days before a reminder" and "Reminders for one proof at most", the `config_text` rows `order_proof_reminder_days` (first value 3, 0 to 365) and `order_proof_reminder_times` (2, 0 to 10).
- No row is the first value; a saved 0 is off and is kept as '0'. A blank box, a fraction or a number past the end is refused and nothing of the screen is saved.

Tests: `test_order_proofs_buyer_reminder`, `test_order_proofs_reminder_settings` in `tests/order_proofs_buyer_test.php`.

Related: docs/memory/commerce/order-line-proofs-buyer.md, docs/memory/platform/maintenance-mode-jobs-wait.md
