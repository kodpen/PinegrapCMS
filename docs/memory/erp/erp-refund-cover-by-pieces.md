---
name: erp-refund-cover-by-pieces
description: View Order's "Return or cancellation" step goes by the refunded pieces: a cent between refund and return invoice, what the return form opens with, the refund after a cancelled exchange
module: return_invoice_found
---

## When is a refund covered by return invoices?
- The step is done when the return invoices credit at least what was refunded. When they credit less, the pieces decide (`erp_order_refund_uncovered()`, `includes/erp/refund_cover.php`): with every refunded piece on a return invoice, the difference is covered as far as the program's own workings of those same pieces lie apart (`erp_order_refund_span()`).
- A refund typed higher by hand is more than that, so it is still told. So is a refund by amount: it names no pieces.
- There is no fixed tolerance in money. The refund by lines dialog on View Order asks the same function before it warns of a refund without a return invoice.

## Why can they be a cent apart?
- The same pieces come to another cent when others of the line went back before, or when the shop's own estimate stood in for the invoice's figure (#23161: 3 of 5 chairs, 914.47 refunded, 914.46 credited). The step then stayed open, offered a second return invoice for the chairs the customer kept, and held back "Refund of the money".

## What does View Return suggest once the return invoice stands?
- What that invoice credits, to the cent (`pg_return_invoice_credit()`): the usual case is the refund after a cancelled exchange. A paper written for more goods than the return's gives the share of the return's lines. Of two returns with the same pieces, the first refunded has the first paper.

## What does the return form open with from View Order?
- An order that is not cancelled: the refunded pieces no return invoice carries yet. When none are known the lines open empty with a warning, unless the refund covers all that is left on the invoice. Goods returned with a refund of 0 on an unpaid order count as well (docs/memory/commerce/order-return-on-account.md). It used to fill in everything left, also the goods the customer kept.
- A cancelled order: everything left. After a refund, the pieces handed over: erp-return-refund-hand-off.md.

Tests: `tests/erp_refund_cover_test.php`, `tests/workspace_change_return_money_test.php`.
