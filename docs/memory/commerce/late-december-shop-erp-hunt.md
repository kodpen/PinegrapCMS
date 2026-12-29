---
name: late-december-shop-erp-hunt
description: Bug hunt (2026-12-28, #23061) over the shop and ERP changes of the last days of December 2026, walked together on one shop: what was fixed, what read clean, what is left
module: preorder, order_part_payment
---

## What was the area?
- What landed in the shop and the ERP from 26 December on, walked together: exchanges, refunds by lines, unit prices, sets, orders on account, opening balances. Thirteen orders were taken from the cart to the last paper, and one order's figures were compared on View Order, My Account, the mails, the invoice, the account and the reports.

## What was fixed?
- A pre-order put off after the sale: the buyer's order page and receipt still named the old day, View Order the new one (`preorder-ship-dates.md`).
- An order on account marked paid with only part of the money receipted: a return that was refunded was taken off twice, once as a refund and once as a credit nobody had paid, so the next return and a cancellation offered 276.93 instead of 315.90 (`order-cancel-deposit-owed.md`).

## What read clean?
- A return with a kept part; a gift card's share; an order wholly paid by gift card or store credit; a return before the payment; an exchange with a difference, then cancelled; a part shipped, the rest returned and cancelled.
- A firm's order with a set, variants and an offer: invoice, part receipt, two returns by credit, cancel, last return invoice, refund. Order, account, VAT Report and Tax Report agree to the cent, and stock comes back once.
- A bank statement with a Currency column: lines of another currency are left out and named; a recorded line stands on the account, and the order still reads what its own invoice received.
- The unit price in the cart and at checkout follows a product offer (11.69 for 0.75 l reads 15.59 / l) and leaves an order offer out; a set shows its own.
- Opening balance lines through a receipt and its cancellation; Aging; Shipping Report; OSS.
- Four limited roles (shop only, ERP read only, packer, reports only): each opens its own screens and reads the same figures.

## What is left?
- Net Total on View Order, its print and the buyer's order page takes off refunds but not goods credited on return invoices (`customer-value-return-invoices.md`): issue #23071.
- The delivery note list leaves out an order older than 90 days with nothing recorded as sent and only some of its units noted, while a pre-order may wait 365 days (`erp_waybill_units_part_sql()`); read in code, not tried.
- Overdue sums in My Account and the panel's queue count invoices, not overdue opening balance lines.
- After an exchange is cancelled, the first order still names the exchange order.

## How is it checked?
- `tests/order_item_preorder_test.php`, `tests/order_cancel_deposit_test.php`.
