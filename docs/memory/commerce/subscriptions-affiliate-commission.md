---
name: subscriptions-affiliate-commission
description: A store-run subscription's recurring affiliate commission is written from each paid renewal order, not by the calendar (#12769); legacy gateway profiles keep the calendar job
module: subscription_renewal, ecommerce, commission_list
---

## How is a store-run subscription's affiliate paid? (#12769)
- Architect (2026-12-02): one `pending` commission per paid renewal order. After `pg_subscription_renewal_order_write()` completed it, `pg_subscription_renewal_run_row()` and `pg_subscription_renewal_confirmed()` call io `commission` → `pg_subscription_renewal_commission_write($row, $order_id)`, under the row's lock.
- It reads the line's recurring commission profile (same `order_id` and `order_item_id` as the subscription) and writes the profile's affiliate code and amount, `recurring_commission_profile_id`, `order_id` = the renewal order. Nothing when the profile is missing or switched off, its amount is 0, or that order already holds a commission of it (`pg_subscription_renewal_commission_values()`, pure).
- Why: a commission is owed for a payment made. The calendar paid for refused charges, kept paying after a cancel and wrote N+1 for N payments.

## How many in all?
- Today-start line, Number of Payments N: the first order's commission covers payment 1, N−1 renewals write one each = N. Later-start line: the first order's commission leaves the line out (`pg_order_lines_charged()`), N renewals write N.
- Cancelled, ended or refused: no renewal order, no commission. `number_of_commissions` is not read for these profiles; the subscription's count ends the payments (`subscriptions-number-of-payments.md`).

## What does the calendar job do?
- `update_recurring_commissions()` (`includes/fn/ecommerce.php`) reads profiles enabled, started, and NOT `pg_recurring_commission_store_run_sql()` (a `subscriptions` row of the profile's order and line, any status). Read at run time, so profiles on running sites follow without a migration.
- Legacy gateway lines (Authorize.Net ARB, Payflow, PayPal Payments Pro, Sage, First Data; no `subscriptions` row) keep the calendar as it was: count, N+1 and the catch-up after a switch-off.
- Once a day, by the first request that claims it: the UPDATE of `config.last_recurring_commission_check_timestamp` names the value the request read, and only the one that changed the row writes. Before #17695 (PR #17748) requests meeting at the check each wrote the period's commission. A run that stops half way loses nothing: the next check walks every period from the first and writes the missing ones (`tests/recurring_commissions_daily_claim_test.php`).
- A changed site time zone writes no period twice: `recurring-commission-time-zone.md`.
- Past commissions were not touched: nothing voided, removed or added.

## What do the screens show?
- Commissions on the Recurring Commission Profiles list and in Edit Recurring Commission Profile's Summary: "Follows paid renewals" for a store-run line (`pg_commission_profile_count_label()`, `store_run` column), else the count or Unlimited.
- The profile is still what the operator works with: switched off, no commission for a renewal; its Amount is the amount written. Cancelling a renewal order voids its commission (`order-cancel-commissions.md`).

## Tested?
- `tests/subscriptions_renewal_test.php` (`test_subscription_renewal_commission_*`, stand-in io), `tests/commission_list_test.php`. No DB run.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-number-of-payments.md, docs/memory/commerce/order-cancel-commissions.md
