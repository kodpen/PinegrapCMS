---
name: order-returns-never-left
description: "Of these, never left the shop" of a return staff record: closing the rest of a line sent in part; its own return, where the answer waits, what the refund makes of it, API never_left
module: return_never_left
---

## How do staff close the rest of a line that will never be sent, on an unpaid order?
- Record a Return Request: the quantity, and under the line "Of these, never left the shop"; then "Approve Without the Goods" and a refund of 0. The order stops waiting for those units, goods that come in are not kept for it, Profit and loss counts no loss, the invoices are as before (#24201). Before, the return was taken for the units that were sent.
- Architect (2027-01-01): asked only in a return staff record and only on a line sent in part, never of a customer; not answered, the count stays as it was; no new door and no column.

## When is it asked, and what can be typed?
- Something of the line was sent, something still waits (`to_send` of `pg_units_to_send()` less the open returns that say the same), and its pieces need no naming. Nothing or all of it sent: nothing is asked (`pg_return_never_left_rooms()`).
- At most what waits; at least what is returned beyond the units still with the buyer: 20 of 30 with 15 sent is 5 to 15. An empty box says nothing.

## Why a number, and why a return of its own?
- A return may hold some of each, so yes or no is not enough. One return goes one way with all its lines: approved without the goods, or sent back, received and asked where it goes in stock. So 30 with 15 never sent become two returns, and the notice names the second (`pg_return_never_left_record()`).
- In one return, "Goods in Stock" would ask for 30 units of which 15 never came: 15 fit would make the others a loss.

## Where does the answer wait?
- In `order_return_items.unsent_quantity`, the line's whole quantity, while `refunded_at` is 0. `pg_return_items_of()` tells the two apart: `never_left` (bool) before the refund, `unsent_quantity` only after it. SQL that reads the column asks for `refunded_at > 0`.
- The refund counts again under its locks: never more than still waits. Units sent since count as sent, and the notice, the return's screen and the site log say so (`pg_return_never_left_gone_text()`).
- A refund that did not go out puts the answer back (`pg_return_unsent_clear($id, $lines)`, `never_left` in the attempt's details). Goods marked received clear it: they had left. A rejected or closed return says nothing.

## What else knows it?
- "Approve the Return" is not drawn and is refused everywhere (API 409 `return_not_movable`): it would ask the buyer to send the goods. The request-received e-mail is not sent. Mails and My Account write "Never sent: nothing to send back".
- The buyer can still return in My Account all that was sent: units that never left take nothing off it (`pg_return_sent_lines()`).
- API: `never_left` of `POST /orders/{id}/returns` (the whole return; 422 `items` above what waits or with `customer_rules`), `unsent_quantity` on each item of an `OrderReturn`. The assistant's card: `never_left`, up to `never_left_up_to` of the order's read.

Tests: `return_never_left_test.php`, `returns_only_sent_run.php`, `returns_without_goods_test.php`, `workspace_change_return_open_test.php`.

Related: docs/memory/commerce/order-returns-unsent-units.md, docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-returns-staff-request.md
