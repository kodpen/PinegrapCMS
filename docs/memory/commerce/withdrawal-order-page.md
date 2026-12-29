---
name: withdrawal-order-page
description: What the customer's order page says of a withdrawal they stated online: its day, its pieces, whether it waits or was answered, on the designed page and the classic one
module: withdrawal_told
---

## What does the order page say of a withdrawal that was stated online?
- (#23109, PR #23128) A box for each statement, the newest first: "The whole order" or "Only some items", the day, the products with their pieces, "Waits for an answer", "Answered" or "Not accepted", and the day of the answer. Before, only a return opened from it showed, so for goods never sent the page stayed silent until the refund.
- The shop's note is shown as "Reason" of a refused statement alone, as its mail does; the note of "Mark handled" is written for the shop.
- `pg_withdrawals_told()` gives the words to both pages: two queries, and those of the line names. A line that is gone reads `#<id>`.

## Who sees it, and when?
- The order's owner signed in; never a receipt e-mail. Also while the online withdrawal is switched off and once nothing more can be withdrawn: what was stated stands.
- A statement whose return stands under "Returns" is listed here too and reads "Answered".

## Where is it drawn?
- Order View widget: the default part `pg_sw_part_order_withdrawals()` (twin `_sdPartOrderWithdrawals()`), flag `has_withdrawals`, between the returns and the link "Withdraw from contract here" ([[withdrawal-links]]). A layout saved before gets it too, as its list `order.withdrawals` is not placed.
- Lists: `order.withdrawals` (key `__ship_to_key`, rows under 0) and inside it `order.withdrawal_lines` (key `__withdrawal_id`).
- Classic order view: `pg_withdrawals_told_classic_block()`, under the returns and above the link.

Tests: `tests/withdrawal_order_page_test.php`.
