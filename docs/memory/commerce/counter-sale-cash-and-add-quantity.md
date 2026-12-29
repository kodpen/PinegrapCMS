---
name: counter-sale-cash-and-add-quantity
description: Counter sale (add_order.php): cash received short of the total is refused before the sale is claimed; the next product's quantity is a whole 1-9999 and a line never passes 9999 (#5772, #5774)
---

## Why is a short cash payment refused?
- The cash receipt is always written for the invoice's whole total, rounded to the smallest coin (`counter-sale-cash-rounding.md`); `received` only works out the change. Received 2 on a total of 6 completed the sale, recorded 6 in the till and marked the invoice paid (#5772).
- Now `local_sale_cash_short($method, $received, $total)` (pure, kurus; `$total` is the lower of the total and its cash) gives the shortfall; `pg_local_order_check()` refuses it before the order is claimed: "The amount received is X short of the total. Correct it or split the payment." (without a till or the cash right "… Correct it to complete the sale.", `counter-sale-who-owes.md`) The screen's `cashShort()` (`assets/js/add_order.js`) checks first and puts the cursor back in Received.
- An empty Received box is the whole total taken, as before. Only `cash` is checked.

## How is the next product's quantity read?
- The "×" box beside the product box is read by `qtyValue()` like a line's own box: a whole number 1 to 9999, else null; `qtyOk()` shows "The quantity must be a whole number from 1 to 9999." and focuses the box, with the product list closed so that it does not cover the message. An empty box is 1. It is a text box (`ui/decimal-boxes-are-text.md`); Arrow Up and Arrow Down step it from 1 to 9999 (`nextQtyStep()`). Before, 1.5 became 1 and 10000 became 9999 silently (#5774).
- The server reads it with `local_sale_qty_input()` (0 refused here) instead of clamping, and `local_sale_add_qty_error($in_cart, $quantity)` refuses an add that takes the product's line past 9999 ("This line can hold at most 9999."): `add_order_item()` adds to the existing line, which the + button then refused.

## Which quick amounts are offered under Received?
- "Exact" and up to three round notes above the total (`quickAmounts()`, `add_order.js`): the next 50, 100, 500 and 1000 above the total itself. A total with kurus (99.50) got no 100 chip before PR #12615: 100 was compared with the total rounded up.

## What do Arrow Up and Arrow Down do in a line's quantity box?
- One step from the box's whole number (`qtyStep()`); while the box holds none (emptied to type, a letter) from the line's own quantity. Before PR #12615 an emptied box read as 0: Arrow Down removed the line without a word.

## What does a sale of 0.00 show in the payment card?
- Only the ways of paying. With lines in the cart and a total of 0 (`nothingToPay()`, `add_order.js`) every part marked `data-sale-when` or `data-sale-when-not` is hidden: the notes about taking or owing money, the till, the split, Received. An empty cart keeps them. A new part about money takes one of the two marks.
- With accounting off nothing is left: `refreshPayCard()` hides the heading and marks the card `.is-bare`, not drawn below lg where the bar holds the button; a product-maximum note keeps it. Before, an empty "Change due" card stood there (#23331).
- `paymentSent()` sends no received amount and turns a split into cash: the server refuses a split without an amount. Before (#23115) the seller read "You take the payment; the invoice stays open…" though the invoice was issued as "Paid".

## Why does an empty cart show no column headings?
- The empty cart is one row across every column, so the headings stood on widths of their own and jumped with the first scan. `thead#pg_sale_head` is `hidden` while the cart holds no line: on the page (`add_order.php`) and in `renderCart()` (PR #12722). Test: `tests/add_order_empty_cart_test.php`.

## Tests?
- `tests/local_sale_qty_input_test.php`, `tests/add_order_cash_test.php`, `tests/add_order_next_quantity_test.php` (Node).
