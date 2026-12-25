---
name: recurring-payment-job-hunt
description: The bug hunt of the recurring payment job script (2026-12-08): the run lock, the PayPal Payments Pro branch ending iyzico lines, the answer read; what read clean
---

## Which area was hunted?
- `recurring_payment_job.php` and its tests: the gate, overlap of two runs, which lines are due, a failed charge or a gone card, the mails, the rows written, amounts.
- The store-run renewals it calls (`includes/fn/subscription_renewal.php`, `subscriptions_account.php`) were hunted before (#11422); here only how the job calls them.

## What was fixed?
- No run lock: a crontab line beside the dispatcher, or a manager's run during a scheduled one, ran the PayPal branch twice. It turns a profile off only after the gateway's answer, so both runs expired the membership and mailed the "profile ended" e-mail. Now `pg_cron_claim('recurring_payment_job')` unless dispatched (`platform/job-script-claims.md`).
- An iyzico recurring line is marked `recurring_profile_enabled = 1` with no profile ID (`submit_order.php`). After a switch to PayPal Payments Pro the job asked PayPal about the empty ID, got 11552 (invalid profile) and ended the customer's membership, revoked the folder and mailed them while the store kept charging. The query now asks only about lines with an ID.
- Each enabled profile logged "Undefined array key" (`L_ERRORCODE0` missing on a success, `STATUS` on a failure) on every run. The answer is read by `pg_paypal_recurring_profile_ended()` (module `subscription_renewal`).
- The activity log counted a revoked folder access even when the user had none left; now only a changed row counts.
- The "profile ended" e-mail is queued and counted only when handed on: the profile is switched off before it, so one the mail server refused was lost and still logged as sent.
- Tests: `tests/recurring_payment_job_gate_test.php`, `tests/job_script_claim_test.php`.

## What read clean?
- The gate (CLI or dispatcher, else a user with e-commerce access) before any work; store-run renewals run first, outside the PayPal branch, so its `exit()` cannot hold them up.
- Double charge, the 1/3/7 ladder, a gone card and amounts in minor units are in the renewal module, read clean by the earlier hunt; the PayPal branch writes no money.
- The membership end date (the calendar day before, `core/membership-day-in-get-file.md`).

## What was left, and why?
- A PayPal error other than 11552 (credentials, timeout) is ignored silently and tried again next run; logging it would need a decision on how loud a daily failure should be. Not a wrong result.

## What happens to the membership when a recurring payment ends?
- When a recurring payment ends, the membership ends for every contact on the member ID (`pg_order_membership_payment_ended()`). Test: `tests/recurring_payment_membership_end_test.php`.
