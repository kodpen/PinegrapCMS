---
name: whole-units-gift-card-credit-invoice
description: The gift card part of an order, an installment charge, store credit for a cancelled or refunded order, a typed amount off and a hand-made ERP document count in the currency's smallest unit (#19916)
module: widgets_cart, order_currency, store_credit_refunds, ecommerce
---

## Which smallest unit do the gift card part, the installment charge, a store credit, a typed amount off and a hand-made ERP document count in?
- The one of the order's own currency (`pg_order_money_step()`), or of the document's or shop's currency where there is no order (`pg_currency_minor_step()`; `pg_shop_money_step()` for the shop's): whole units for yen, won and Chilean peso, hundredths for every other currency (PR #20015).
- The functions take it as a last parameter, 1 by default; euro, dollar, lira and Kuwaiti dinar keep their figures to the hundredth.

## The gift card part of an order?
- `pg_gift_card_lines_part($charged, $discount, $step)`: the discount's share and the tax of the gift card lines are whole, and with the other lines they add up to the goods. The cart, the classic checkout pages and `submit_order.php` call it alike.
- Before: 1,999 yen (10%, a gift card) and 980 yen (8%) less 447 yen gave a part of 1,868.96. It is 1,869. Lines charged in hundredths keep theirs.

## What is a store credit worth in a yen shop for a dollar order?
- $10.05 at 150.5 is 1,512.53 yen: the card holds 1,513. `pg_order_card_to_base()` goes up to the shop's own smallest unit, so a card is never worth less than its refund; it is less than one unit more.
- What an order takes off a card and what its refund gives back are worked out alike, so they are the same figure.
- What may still be refunded, `orders.refunded_amount`, the `order_refunds` rows and the ERP's entries are written in the order's currency from the refund itself, never read back from the card: a whole refund leaves nothing over.
- Where one unit of the shop's currency is worth more than one of the order's (a rupiah order in a yen shop), the card can pay a little more than the refund there, below one yen's worth.

## The bonus and its previews?
- The bonus is whole in the order's currency, then converted. The cancellation, its two previews in View Order and the API's dry run (`order_payment_refund.php`) all give `pg_order_money_step()`: 1,990 yen with 5% at 0.0067 is $14.01 in each.

## An offer's typed amount off?
- 400.50 typed in a yen shop is 401 yen: 1,999 costs 1,598. The cart did so already (`pg_market_cart_offer_row()`); the product pages and quantity prices took 400.50 and said 1,599.
- One rule for all: `pg_offer_product_discount_price()`, never below zero.

## A hand-made ERP document?
- `erp_manual_lines_build($lines, $step)` rounds a line's total and its discounts, `erp_rate_vat($lines, $step)` the taxes and withholding. 1,999 yen at 8% has a VAT of 160, not 159.92. Net and VAT add up to the total on each line and on the document.
- Every caller gives the document's currency: invoice, issue, quote, purchase order, API, repeats, incoming e-invoice (a supplier's hundredths are then a rounding it warns of, not a refusal). An e-invoice, the PDF and the exports read the stored figures.
- The editor's preview follows (`currentStep()`, `lineAmounts()`, `rateTaxes()` in `erp_invoice_editor.js`); the server names the steps in `data-currency-steps`.
- The unit price stays as typed. A draft saved in hundredths before becomes whole when it is saved or issued; issued documents keep their figures.

## Tests?
- `tests/whole_units_places_left_test.php`; the preview runs there under Node beside the server's figures.

Related: docs/memory/commerce/order-part-whole-units.md, docs/memory/commerce/own-currency-whole-units.md, docs/memory/erp/erp-vat-per-rate-group.md
