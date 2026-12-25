---
name: zero-rate-zone-pays-no-tax
description: A buyer in a tax zone of 0 % pays the shipping without its tax, as the goods; a product with its own rate is still taxed there; the one function both ask (#20398)
module: charges_untaxed
---

## What does a buyer in a tax zone of 0 % pay for the shipping?
- Where the shop's charges hold tax, the cost without it, as an address outside every zone does: 8.40 is 7.06 at a shop's own 19 %. The card surcharge follows, as a share of what is paid.
- Before #20398 the goods went without tax and the shipping was charged at 8.40.

## Are all goods without tax in such a zone?
- No. A product with a rate of its own is taxed at it: a shop that keeps its rates on the products sets its zone to 0 (`product-tax-rate.md`). The database gives the zone's rate as the text `0.000`, which PHP takes for true, so `pg_order_line_tax_rate()` goes on to the product's rate. Do not "fix" that with a cast: such shops would charge no tax.
- So the recipient pays no tax only while none of its goods charged today is taxed. With one taxed product the shipping stays as typed and the invoice shares it between the goods' rates (`erp_order_charge_lines()`), as for any order of two rates.
- A shop whose own zone is 0 sees no change at home: its own rate takes nothing out.

## Which function says whether a buyer pays tax?
- `pg_buyer_line_tax_rate()` (`includes/fn/charges_untaxed.php`): the rate of one line, with the box, the reverse charge, the zone, the list and the product. `update_order_item_taxes()` writes it to the line, and `pg_recipient_pays_no_tax()` is handed the same rates for the shipping. A new case goes in there, never into one of the two callers.
- An address not known yet pays.
- What is taken out is the rate this product carries for a buyer at the shop's own address, never the home zone's as such; a test holds the two equal for every class, own rate and switch.

## What was left?
- A zone of 0 % for a state of the shop's own country, in one order with an address that is taxed: the totals agree, but the invoice shares the whole shipping between the goods. `pg_order_recipients_apart()` sets only an address abroad apart, as at home it cannot tell such a zone from goods of 0 %.

Tests: `tests/charges_untaxed_test.php`.

Related: docs/memory/commerce/charges-of-an-untaxed-buyer.md, docs/memory/commerce/product-tax-rate.md
