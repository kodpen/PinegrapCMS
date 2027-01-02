---
name: newest-money-rules-together-hunt
description: Bug hunt (2027-01-02) of one shop with the ERP, the newest money rules on one order: gift card shortfall, whole discount, restore, supplier goods; no fault in them
---

## How was it walked?
- Orders by hand, then months of random steps: place, pay, invoice, cancel, restore, return, return invoice, receipt, tax and exchange rate changed in between, a pre-order's day moved, stock taken away before a restore, refunds as store credit. In dollars and euros, prices with and without tax.
- The shop: a zone of two named taxes, products at 19, 7 and 0 %, two stock locations, a supplier feed's product, a pre-order, coupons down to 100 %, a customer with store credit, tills in two currencies; invoices by hand, on payment and on shipping; automatic receipts.

## What was held against what after every step?
- The order's parts and its total; its invoice and total plus gift cards; the Tax Report's tax and the invoice's; the named taxes and the lines' tax; return invoices within the invoice; money given back within what came; each account and its entries; stock by location.
- By hand for a few orders: the VAT report, the aging report and the till.

## What read clean?
- A card that fell short on an order whose goods a coupon takes whole: shipping's VAT, the shortfall paid later, its refund after a cancel, by hand and as store credit, in euros too; the account ends at 0 once the return invoice is made.
- A restore that misses units: the next cancel gives back only what was taken.
- Returns and return invoices after the tax rate or the exchange rate changed.

## What looks wrong and is not?
- An order the cards were to pay whole has no payment method, so its shortfall gets no automatic receipt and its invoice stays open by it (`erp-auto-receipt-on-payment.md`).
- A return refunded before its return invoice leaves the account owing until that is made.
- An order that names another person than its account's contact is not invoiced by itself.

## What was left?
- #24423, needs a decision: Profit and loss counts a supplier feed's goods at no cost, the order's Profit card at the feed's buy price.

## What was not tried?
- A typed document with two taxes and a withholding beside an order's own invoice; a put-off pre-order then partly cancelled and refunded; a supplier feed's run between orders.
- The screens (widths, dark, Turkish), the order's e-mail and printout, the shipping report and the CSV files beside the books.
- Payment services with a live key, a yen shop, exchanges, goods sent again.

Related: docs/memory/commerce/gift-card-rest-paid-record.md, docs/memory/erp/erp-charges-vat-goods-free.md, docs/memory/commerce/order-restore-missed-units.md, docs/memory/commerce/balances-random-steps-hunt.md
