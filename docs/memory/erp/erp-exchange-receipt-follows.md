---
name: erp-exchange-receipt-follows
description: An exchange order follows the buyer's receipts on its ERP invoice: a part lowers what is asked, the difference paid is recorded, a cancelled receipt asks again; bank line match
module: order_return_paid, erp_settled
---

## Does a receipt on an exchange order's invoice reach the order?
- Yes (architect, 2026-12-28, by `workflow/decisions-made-product-278.md`: an order follows its invoice). Before, an order was marked paid only when its invoice closed in full. An exchange invoice stays open by the return's part, so a receipt of the difference left the order asking for it, and Payment Received for many orders booked it a second time.
- One place decides, for every way the money comes or goes: `erp_invoice_refresh_paid()`, through `pg_order_exchange_follows_invoice()`, in the receipt's transaction.

## Which money counts?
- The buyer's own: `pg_order_exchange_received()`, SQL `pg_erp_settled_exchange_sql()`. Receipts alone, no gift card and no closed remainder.
- What the return moved there never counts, by the rule of `erp_order_exchange_moved()`: a receipt filed before the exchange order was made, one of the first order, one that stood on the first invoice. Never more than `orders.return_paid`: what stands beyond it is the buyer's.

## What happens to the order?
- Money below the difference: `pg_order_short_asked()` and its SQL are lower by it. Payment Received (alone with the automatic receipt, or for many), My Invoices, the invoice e-mail, the reminders, the late fee, the printed order, the API, the Workspace and a flow's "Amount still due" ask for the rest alone.
- Money that covers it: recorded by `pg_order_gift_card_short_paid()`, with one payment mail that names the whole difference.
- Money that covered it and no longer does: `gift_card_short` is the difference again (total less `return_paid`), also where Payment Received was pressed. The cancel's confirmation names the order; the Site Log names what is asked for now. A cancelled order keeps its state.
- Payment Received pressed with no receipt stands: taking a part receipt off changes nothing.
- `paid_at` is the day the order was made; it never follows such an invoice.

## Which readers must not use the lowered figure?
- Revenue and `pg_order_gift_card_short_paid()` read `pg_order_short_waited()`: the rest of goods not given back, whatever came in. With the lowered one a part payment would leave the revenue.

## What does a bank statement line match?
- An exchange order's invoice by what its buyer still owes (`erp_bank_open_invoice_query()`): a line of 4.00 finds the invoice of 18.00, one of 18.00 does not, and once the difference is paid none does.
- The Workspace payment proposal asks "how much came in" with the same figure; its open amount stays the ledger's.

## What is left?
- A buyer's money received before the exchange order was made and allocated later reads as the return's, up to its part: nothing tells the two apart.
- A cancelled invoice has no allocations. Where the account's credit is read as the order's money (`erp_order_exchange_guess_off()`), a part receipt tied to no order is not offered back by itself.
- A payment recorded again after its receipt was cancelled is mailed again, as for a bank transfer.

Tests: `tests/order_exchange_receipt_test.php`, `tests/order_short_asked_test.php`.

Related: docs/memory/erp/erp-exchange-invoice-owed.md, docs/memory/commerce/order-rest-goods-back.md, docs/memory/erp/erp-receipt-corrections-and-gift-card.md
