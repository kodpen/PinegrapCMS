---
name: bug-hunt-areas-referral-rewards
description: Bug hunt of the referral rewards (2026-12-05): the signed code, pg_referral_check(), the reward at completion, its take-back and restore; one fault fixed (#13786), what read clean
---

## What was the area?
- `includes/fn/referral.php` and its callers: the signed code on the affiliate rails, `pg_referral_check()`, the commissions row and store-credit reward at completion, the take-back on cancel or refund, the reward again on restore. The third hunt here, after `bug-hunt-referral-money.md` and `bug-hunt-areas-referral-programme.md`.

## What was fixed (#13786)?
- A cancellation that voided the payment (or whose refund staff marked as processed) writes `refund_status = 'refunded'` but no `refunded_amount` and no `order_refunds` row. Restoring the order read it as paid in full and gave the referrer a new reward card for an order whose money went back.
- `pg_referral_refunded_amount()` (pure) counts the whole `total` as refunded once `refund_status` is `refunded`; `pg_referral_refunded_total()` and the Referrals Report's value read it. Test `test_referral_refunded_amount_counts_a_cancellation_refund`.

## What read clean?
- The code: HMAC signature with `hash_equals`, one spelling, the affiliate's shape never a referral's; arrival keeps the code with tracking on or off, the friend's offer only when none is there.
- Completion: the call only when no affiliate rate, the order already `complete` when it runs, the checks in order, the month's room and the `done` guard under the lock, the busy list and its retry by the general job.
- Take-back: the guarded `paid` → `ineligible` write, cards by the marker newest first, what was spent noted; every refund path that writes `order_refunds` (order screen, return) calls `pg_referral_order_refunded()` after its row; a cancelled order's store-credit refund needs none (the cancel took it).
- Restore: after `pg_order_restore_commissions()` (which touches only pending/payable rows), after the refund flag is cleared unless refunded; the guarded `ineligible` → `paid` write.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/referral-rules.md
