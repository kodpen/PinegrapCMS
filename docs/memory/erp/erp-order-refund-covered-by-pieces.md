---
name: erp-order-refund-covered-by-pieces
description: When View Order's "Return or cancellation" step asks for a return invoice after a refund: by the pieces that came back, not by the amount; what a return's refund is suggested from (#23161)
module: return_invoice_found
---

## Which amount is suggested for a return that has its return invoice?
- The one the return invoice says for the goods, a shipping line on it left out: `pg_return_refund_plan()` takes `pg_return_invoice_goods_total()` once `pg_return_invoice_found()` finds a paper with exactly this return's pieces. The parts of a set the buyer kept are off that paper already, so they are not taken off again.
- A paper with more than this return's pieces says nothing about it alone: the amount is worked out on what is left of the invoice, as for a return without a paper.
- Before, the amount was worked out anew on the pieces still on the invoice. Three of five chairs of 281.59 with 8.25% tax were 914.46 on the paper and 914.47 in the refund that followed a cancelled exchange.

## When does the step ask for a return invoice?
- Only when more was refunded than the return invoices cover (`orders.refunded_amount`), and then by pieces (`pg_return_invoice_open()`): those of the refunded and exchanged returns and those the order screen's refunds by lines noted, less those the invoice's standing return invoices carry.
- Every piece is covered: the step is done, whatever the amounts, and it says both amounts. So the money step after it goes on. A cent of tolerance would not do: a person may give back more than the goods were worth.
- Some are not covered: the button opens the return form with only those pieces (`qty[<invoice line>]` in the address).
- No piece is known (a refund typed as an amount, lines that do not line up with the invoice): it asks as before. The form opens with every line only when the whole invoice was refunded, else with empty lines, since what the customer kept is not known.
- Nothing is stored: an order standing with the cent reads right at once.

## Which pieces count?
- As the points count them (`pg_credit_points_units_taken()`): a return that gave money or was exchanged is added to the noted pieces; one that only records a refund made elsewhere may name the same pieces, so the larger counts. Never more than the line still has.
- A set the buyer kept whole is on no return invoice and is not counted.

Related: docs/memory/erp/erp-order-cancel-and-refund.md, docs/memory/commerce/order-exchange-press.md
