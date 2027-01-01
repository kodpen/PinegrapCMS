---
name: charges-of-an-untaxed-buyer
description: The shipping, the surcharge and the instalment charge of a buyer who pays no tax are charged without the tax they hold: who, at which rate, and which places ask for the amount (#19881)
module: charges_untaxed
---

## What does a buyer who pays no tax pay for the shipping?
- Where the charges hold tax (`pg_order_charges_taxed()`), the cost without it: the net the invoice of a buyer in the shop's own country shows for the same goods (8.40 is 7.06 at 19%). `pg_charge_without_tax()` splits as `erp_order_charge_lines()` does; a test holds the two equal on random orders. The rule and who decided it: `workflow/decisions-made-product-333.md`.
- The rate is the shop's own (`shop-own-tax-rate.md`), by product. Goods a discount took whole still count, by their amounts before it (`erp/erp-charges-vat-goods-free.md`). A shop with none, one whose charges hold no tax (the United States) and one with tax off see no change.
- Before #20175 such a buyer paid the whole 8.40, which the shop invoiced at 0 %.

## Who counts?
- One answer: `pg_recipient_pays_no_tax()`: the box, a reverse charge for that address, an address in no zone and on no list, or a zone of 0 % that taxes none of its goods (`zero-rate-zone-pays-no-tax.md`). Each recipient for itself, by its own goods.
- Not goods of 0 % at home, or an address not known yet: charged as typed.
- An exchange order (`orders.follows_order_id`): the recipients whose lines have no tax, as in the first order. Asked by the certificates of today it charged the delivery with tax once the certificate had ended (PR #22550).

## And the card surcharge and the instalment charge?
- Nothing is taken out of them. They are a percentage of what is paid, and that is without tax already: 3 % of 107.06 is 3.21, the own buyer's 3.82 less its tax. Taking it out again would charge 2.70. A gift card lowers them as it lowers anybody's.

## Where is the amount kept?
- The open cart's `ship_tos.shipping_cost` stays as the method gives it, as the buyer's tax can still change. Never sum it for an open order: ask `pg_order_shipping_costs()` (or `pg_order_shipping_sum()`, `pg_order_ship_to_rows()` for rows).
- A placed order holds what was charged (`pg_order_shipping_costs_store()`, a compare-and-set on an order still open), so its receipt, e-mails, returns and the API read it as it is. Orders from before keep their amounts.
- An address only the express order form shows is handed over by `update_order_item_taxes()` (`pg_order_tax_addresses()`).

## What if one recipient is taxed and another is not?
- The untaxed one's shipping is a line of its own at 0 on the invoice and the rest is shared by the other goods (`pg_order_shipping_apart()` marks the lines; the checkout's `pg_order_charges_reachable()` settles the same way). Orders from before the first such cart (`config_text` `shipping_apart_since`) are invoiced as before.

## What does the buyer see?
- "No tax: this charge is without tax." under the shipping in the cart, the express order and the preview; "a part of this charge" for a mixed order. The Accounting settings say it under "Tax on shipping and surcharges".
- A classic express order page shows the line after its first Update, as its script redraws the amount alone.

## What has no such charge?
- A renewal, a counter sale and `POST /orders` carry no shipping and no surcharge. The API has no quote route; one that is added asks `pg_order_shipping_costs()`.

Tests: `tests/charges_untaxed_test.php`.

Related: docs/memory/commerce/zero-rate-zone-pays-no-tax.md, docs/memory/commerce/shop-own-tax-rate.md, docs/memory/erp/erp-order-charges-vat.md, docs/memory/commerce/buyer-pays-no-tax-hunt.md
