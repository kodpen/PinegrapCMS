---
name: erp-charges-vat-goods-free
description: The VAT of the shipping and surcharges when a discount takes the goods whole or they have no price: shared by the goods' amounts before the discount, from which order on (#24277)
module: charges_untaxed
---

## What VAT does the shipping hold when the goods come free?
- Architect (2027-01-01): that of the goods. The charges are a price that goes along with the goods and take their rate; when nothing is left after the discount the charges are shared between the rates by the goods' amounts before it. Goods of 20.00 at 19 % with a discount of 20.00: a shipping of 5.95 is 5.00 and 0.95, as with a discount of 19.99. Before, it was 5.95 at 0 %.
- One minor unit left of any line, a donation or a gift card included, and the rule of `erp-order-charges-vat.md` holds.
- Known limit, accepted by the architect (2027-01-01): when only a donation or a gift card at 0 % is left after the discount, the shipping stays at 0 %. It should have taken the rate of the goods sent; left because it is rare.
- Goods whose price is zero (an offer that took the line's own price down keeps no earlier price on the line) weigh the same each, whatever their quantity. They were at 0 % before too.
- Goods all at 0 %: the charges stay at 0 %. A gift card or store credit that pays everything is a payment, not a discount: nothing changes.
- The lines sent to nobody and the recipient who pays no tax are left out as `erp-shipping-vat-sent-lines.md` and `commerce/charges-of-an-untaxed-buyer.md` say.

## Where is it decided?
- `pg_orders_shipping_apart()` marks every line of such an order `whole`, its weight (`pg_order_goods_free()`, `pg_order_charge_whole_weights()`); a caller whose amounts are before the discount hands the discount over. `pg_order_charge_whole_groups()` makes the rates' groups of it for the checkout, the invoice, the taxes by name and the tax report, each only when nothing else is left to share by.
- What reads the invoice's lines (Profit and loss, the order's profit, the VAT report, credit notes, e-documents, the order screen's Paraşüt buttons) follows `erp_order_lines()`. Names of taxes on the invoice: `erp_order_invoice_taxes()`.

## Does the buyer pay another amount?
- No: 5.95 is 5.89, 5.56, 5.51, 5.41, 5.00 and 4.96 without tax at 1, 7, 8, 10, 19 and 20 %. Only a charge no amount reaches goes a minor unit lower, as beside paid goods (5.97 at 20 % is 5.96).
- A buyer who pays no tax pays 5.00 in place of 5.95, as beside paid goods: the tax was left in before.

## From which order on?
- Those placed after the first cart with nothing left wrote the moment into `config_text` `shipping_whole_since`, of type `online` alone. Older orders and issued invoices keep their shares.

Tests: `tests/charges_goods_free_test.php` (a thousand random orders from the checkout to the invoice, the tax report and the credit note), `tests/charges_untaxed_test.php`.

Related: docs/memory/erp/erp-order-charges-vat.md, docs/memory/erp/erp-shipping-vat-sent-lines.md, docs/memory/commerce/charges-of-an-untaxed-buyer.md
