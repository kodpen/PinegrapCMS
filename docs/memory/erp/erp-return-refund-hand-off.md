---
name: erp-return-refund-hand-off
description: View Return and View Order hand the refunded quantities to Return an Invoice through the session under a key (refund=…): reload, a lost session, less money than the goods, the shipping given back too
module: return_refund_less
---

## How do the refunded quantities reach the return invoice?
- After a refund View Return, and View Order after a refund by line, go on to `add_erp_return.php?invoice_id=…&back_order=…&refund=<key>`. `erp_return_hand_off_keep()` keeps the quantities per invoice line in the session and gives the key; `erp_return_hand_off_read()` reads them for that invoice only. It keeps the `return_id` too (0: a refund by line), so the paper leaves out what that return's buyer kept.
- Before (#18544) the address carried `qty[<line>]=<n>` for every line, 15 to 20 characters each. A return of several hundred lines passed what a server takes (IIS 2,048 characters, Apache and nginx about 8 KB): its error page came after the money had gone back. Past `max_input_vars` the last quantities came empty, and a reload after a refused date filled in everything left on the invoice.

## What do reload and Back do?
- The refund is a post that ends in a redirect, so neither asks for it again. The quantities stay in the session after the form is drawn, and the key travels through the form, so a reload, Back and a refused save all show the refunded quantities again.
- Each refund has its own key: two refunds of one invoice in two tabs do not mix. The last `ERP_RETURN_HAND_OFFS_KEPT` are kept.

## What if less was given back than the goods are worth?
- The quantities are still whole pieces, and the screen warns: what was refunded, what the goods are worth, what the store would owe, and that 0.5 is half of one piece (`pg_return_refund_less_text()`, `includes/fn/return_refund_less.php`; the worth is `pg_return_refund_less_worth()` of the plan read before the refund: `rest`, no more than payment and gift card still hold).
- Of a set's part that came back later it does not name the quantity: the part has none on that screen, so the paper credits it in full, and the warning says to refund the rest or wait (#23891).
- An order paid in part by a gift card is warned about too: the payment service gives back its own part alone, the paper credits the goods whole (#23891; before, the card's suggested amount hid it).
- Before, a course left after two of its four days (216.50 of 433.00 given back) got a return invoice of 433.00 with nothing said, and View Order's "Record the refund" then asked for the whole 433.00.

## What if the shipping was given back too?
- The card says to add the shipping when the whole order comes back. A refund that comes to exactly the goods and a charge of the order (shipping, surcharge, or both) opens the paper with that charge as well, when the invoice still holds it: `pg_return_refund_more_quantities()` (`includes/fn/return_refund_less.php`). Any other amount above the goods names no line.
- Before, $106.18 of an order of $106.18 opened a paper of $94.18, and View Order then asked for a second one for the $12.00.

## What if the session no longer has them?
- The lines open empty with a warning, never with everything left on the invoice: that would credit goods whose money was not given back.

## Does an address with qty[…] still work?
- Yes, it is read as before. An address with neither opens with everything still returnable, except from an order that is not cancelled (`back_order`): erp-refund-cover-by-pieces.md.

Tests: `tests/erp_long_documents_test.php`, `tests/return_refund_less_test.php`.
