---
name: order-refund-lines-without-erp
description: A refund on View Order names its lines with the ERP off too: optional lines, a sum that may be lowered, what the window says without a line, who may, the API, the shared reader of the order's lines
module: order_refund_lines
---

## Can a refund name its lines on a site with the ERP off?
- Yes, since #23931 (PR #23976), through a payment service and from the till. Before, it was a sum: the money of one pre-ordered unit went back and all three units went on waiting and were kept for the buyer. Decision: `workflow/decisions-made-product-495.md`.
- With the ERP on nothing changed: lines alone (`pg_order_refund_lines_needed()`), and the amount is the return invoice's.

## What does the window do?
- `pg_order_refund_lines_body()`: the lines at 0, the amount at all that is left. A chosen line sets the amount to what the lines come to (`erp_refund_preview`, the refund's own plan); back at 0 it is the whole rest again.
- Without a line it says how many units go on waiting (`pg_order_refund_units_waiting()`), on an order that has some. A counter sale counts its pre-order units not handed over; another order the units of its addresses not sent.
- "Put back into stock" and what the lines take back: as in the ERP's window, whose table it shares (`erp_order_refund_table_html()`).

## How much?
- The lines' worth or less, at most what is left; more: `amount_mismatch`. 0 only for lines worth 0; a box without a number is refused, never read as the whole worth (`pg_order_refund_lines_sum()`).
- The chosen units come to all units given back so far less the earlier ones (`pg_order_refund_lines_worth()`, #24053), so the refunds add up to the order to the cent. Priced alone, a cent could stay on an order given back whole. A customer return is priced on the same lines (#24099): with figures of its own about one order in 25 given back by both kept a cent and never closed.
- Whole units only, on the order's own lines; shipping and a surcharge may go back in part (`pg_order_refund_lines_part_refusal()`).
- A lowered sum still gives back the whole unit. The rest of its money can go back later as a sum.
- All of the money cancels the order, but chosen lines do not while a gift card or store credit still pays for goods left on it: [[order-refund-cancels]].

## Where do the lines come from?
- `pg_order_refund_lines()`: `pg_order_refund_lines_read()` and `pg_order_refund_lines_own()`, moved out of `erp_order_refund_lines()`, which calls them for an order without an invoice. With the ERP off always the order's own lines, on an invoiced order too; units refunded on that invoice still count.
- `pg_order_refund_lines_load()` never loads `includes/erp/bootstrap.php` with the ERP off, only the files that work out the figures: money, products, order_bridge, returns, document, order_refund.

## Who may?
- Through a service: whoever refunds on View Order. From the till: `pg_order_refund_till_may()`, role below 3 or `manage_ecommerce`, the gate of the return screen.

## And the API and the Workspace?
- `POST /orders/{id}/refund`, method `service`: `lines` optional, `amount` may be lower than they come to. The till is not open there.
- An assistant's change refunds an amount, as before (`workspace/assistant-chain-order-refund.md`).

Tests: `tests/order_refund_lines_test.php`.

Related: docs/memory/commerce/counter-sale-refund-by-lines.md, docs/memory/commerce/order-refund-by-lines-gives-back.md, docs/memory/api/api-refund-through-service.md
