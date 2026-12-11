---
name: subscriptions-hunt
description: The bug hunt of store-run subscriptions (2026-12-11): a resumed later-start line kept on its start date series, the cancel words of a paused row; what read clean, what was left
module: subscriptions
---

## Which area was hunted?
- The operator's Subscriptions screen and row page (`view_subscriptions.php`), My Account's pause, resume, cancel and update card (`subscription_action.php`, `subscription_card.php`), the status moves and their lock, period dates, the 1/3/7 ladder, Number of Payments, renewal orders, events, mails, webhooks and the API's subscription routes.
- Left out: the gateway drivers' charge code, legacy gateway profiles, recurring affiliate commissions, `recurring_payment_job.php`'s PayPal branch (`platform/recurring-payment-job-hunt.md`). `confirm_subscription.php` is the newsletter's double opt-in, not a store subscription.

## What was fixed?
- A paused line that started after the order day (`subscriptions-later-start.md`), resumed after its charge date, got `next_charge_at` on the order day's series, while the renewal job charges it on the start date's: monthly, ordered 3 Jan, started 20 Jan, resumed 25 Mar was charged 3 Apr and again 20 Apr.
- Now `pg_subscription_transition_fields()` anchors on `pg_subscription_later_start_at()` of the first order line's `recurring_start_date`, which `pg_subscription_set_status()` reads with the row (`subscriptions-resume-charge-date.md`). Test: `tests/subscriptions_test.php` `test_subscription_resume_keeps_a_later_start_series`.
- Cancelling a paused row said "No further charges will be made and the subscription ends." (My Account, the designer's canvas twin) and "Nothing more is charged and the subscription ends" (the operator's confirm), but the row keeps its paid date ("Runs until") and the job ends it only then (`pg_subscription_cancelled_is_over()`). Only a past_due row now gets the "ends" words. Test: `tests/subscriptions_account_test.php` `test_subscription_customer_cancel_words_follow_the_paid_period`.

## What read clean?
- Ownership of My Account's moves, the form token and POST-only gate, `send_to` through `pg_safe_redirect_path()`, the https-only card redirect; the card link's signature, expiry and closed states.
- The move lock against the renewal, the status-conditioned writes, the 1/3/7 ladder, held rows and their 7-day end, Number of Payments (`pg_subscription_renewal_payments_left()`), the renewal order's figures in minor units, price notices and their amount rounding.
- The operator's filters, order, refusal words and order cells; the API's row rule, 404 for another customer's row, dry run before the move, `updated_since` (every write stamps `updated_at`).

## What was left, and why?
- The operator's notice after a cancel always says "it runs until the end of the period already paid", also for a past_due row that ends at the next run; the move's answer does not carry the status it left. Words only.
- The list on `view_subscriptions.php` is sorted in the browser by Subscription, newest first, so the server's order (running rows by next charge, `subscriptions-operator-screen.md`) is not what staff see first. A choice of the list driver (`ui/list-table-order-side-lists.md`), not changed here.
- A paused row shows "Next charge" with a date that may already have passed; the resume moves it. Words only.
- The update-card page opened from a mail (`subscription_card.php`) writes no `card_update_opened` event, as My Account's does. History only.

Related: commerce/subscriptions.md, commerce/subscriptions-account.md, commerce/subscriptions-operator-screen.md, commerce/subscriptions-resume-charge-date.md
