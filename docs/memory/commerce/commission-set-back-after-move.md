---
name: commission-set-back-after-move
description: A commission paid before a move to another base currency and given another status later is converted once, by every move since, in pg_commission_status_save(); how its paid time is read
module: base_move_past, commission_list
---

## What happens when such a commission is set back?
- `pg_commission_status_save()` converts the amount at the rate of every move since it was paid, in their order, each with `round()` (`pg_base_move_amount()`), and writes a Site Log line with both figures and their codes. $9.99 at 0.5 is due at 5.00 EUR; before, at 9.99 EUR.
- Any status but Paid does it, Pending and Ineligible too: the row says which base its figure is in only while it is Paid. Saved as Paid again it is not written at all.
- Edit Commission says the new figure under Status before the save and both figures in the notice after it. The status totals and My Account counted a paid one at the converted figure already, so their sums do not jump.

## How is it known when it was paid?
- There is no column for it. `last_modified_timestamp` of a Paid row is the time of its last save, and no save touches a Paid row of before a move while it stays Paid. So status Paid and a time not later than the move's `at` mean: the figure is in the base that move left.
- The save that converts writes the time of now, at least one second after the last move, so it is never converted twice, also in the very second of a move.
- Times are Unix seconds, no time zone is involved.

## Where are the moves before the last one?
- In the move's record (`base-currency-move-job.md`), `earlier`. One made before the record kept them (#20614 and older) is lost once a second move replaced it: such a commission is converted by the moves known.
- A base changed without a move in between ends the list: nothing says what the older figures are worth.

## And while a move is under way?
- The save waits until the job is past the row (`pg_base_move_settle()`), then reads the move and the base afresh under the row's lock. While the move is opened and the new base not written yet it answers `changed`: try again.

## Which ways change a commission's status?
- Edit Commission, `POST /commissions/{id}` (MCP too) and an applied Workspace proposal: all through that save. The list has no bulk status button and flows have no such action.
- An order's cancellation and its restore write only Pending and Payable rows (`order-cancel-commissions.md`), a referral's row follows its order: neither meets a paid commission of an affiliate.
- No screen and no route edits the amount.

Tests: `tests/commission_set_back_test.php`, `tests/base_move_past_test.php`.

Related: docs/memory/commerce/base-currency-changed-hunt.md, docs/memory/commerce/base-currency-move-balances.md, docs/memory/api/api-commission-writes.md
