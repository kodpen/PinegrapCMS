---
name: order-cancel-points
description: A cancellation takes the reward points of the units no refund or return counted yet, each unit once; Restore Order gives back what it took, from the record left on the order (#18435)
module: store_credit_points
---

## Which units' points does a cancellation take?
- Per line, the units still with the customer: the line's quantity less `pg_credit_points_units_taken()`, the count a refund by lines and a return use too (`store-credit-points-take-back.md`), whichever way and in whichever order the others left (`pg_credit_points_of_cancel()`, #19468).
- At the products' points now. A product whose points changed after its own refund does not move the other lines' figure.
- An older refund note that names no lines tells only its points; they are taken off the sum.
- Symptom fixed: a line refunded by lines on the order screen, then its return recorded with 0, then a cancel: the line was subtracted twice and the customer kept its points. With changed points a cancel could take more or less than the rest gave.

## Can a line give a fraction of a point?
- No: `products.reward_points` and the balance are whole numbers, and a line gives its product's points times the quantity.

## Where is the balance shown?
- My Account and Edit User, both read from `user.user_reward_points`. The order screen shows no points and there is no points history; the activity log and the notes on `order_refunds` name what was taken.

## What does a restore do with reward points?
- `process_order_cancellation()` takes the order's points (`store-credit-points-take-back.md`) and records what it took; `pg_order_restore_cancelled()` calls `pg_credit_points_order_restored()`, which gives the recorded figure (not today's) to the recorded account and closes the record. Less the points of units refunded while it was cancelled (`pg_credit_points_of_restore()`, PR #23932): an unclear refund settled then notes its lines and takes no points, and the restore gave them all.
- A cancellation with an open record takes nothing. After a restore the record is closed, so the next cancellation takes the points again, once.
- Symptom fixed: cancel, restore, cancel took the points twice, and a restore left the customer without them.

## Where is the record?
- An `order_refunds` row with `refund_type = 'points'` and `amount_cents = 0`; its `notes` read `Reward points taken by the cancellation: N user:ID` while open, `Reward points given back by the restore: N user:ID` once closed. No schema change; without the `notes` column nothing is recorded.
- It is no refund: `pg_order_has_return()` leaves the type out. New code that counts `order_refunds` rows must do the same, for `gift_card_rest_paid` too (`gift-card-rest-paid-record.md`); code that sums amounts is not affected.

## What of points already turned into store credit?
- The card that was cut stays cut. Its worth comes back as points: all the missing points when the cards gave their full value, the part they gave at the conversion rate otherwise (`pg_credit_points_of_cut()`), none when the credit was already spent.

## Two people at once?
- Taking and giving back run under the named lock `pg_order_points_<order id>` and act only while the order's status is the one their own step wrote; the record is closed by an `UPDATE` guarded by its open note.

## And a return whose refund had no answer yet?
- It counts as refunded, so a cancel leaves its units out. Their points go with the refund's outcome (PR #24064): paid, off the customer alone (`pg_credit_points_lines_refunded()`); not paid, off and added to the record (`pg_credit_points_return_undone()`). Before, the customer kept them for good.

## What is not covered?
- Orders cancelled before this fix have no record: a restore gives them nothing. Not retroactive.
- The other steps of a cancel and a restore (stock, commissions, issued gift cards) share no lock (#18508).

## Tests?
- `tests/store_credit_points_take_back_test.php`.
