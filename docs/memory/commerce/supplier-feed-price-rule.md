---
name: supplier-feed-price-rule
description: Supplier feed amounts (Turkish and English separators, stock text, net of VAT) and the F4 price rule: margin, fixed, rate, ,90 or ,99 endings, floor, category and brand rules
module: supplier_feed
---

## How is an amount in a feed read?
- `pg_supplier_feed_parse_amount($text, $decimals = 2)`: minor units, rounded with `round()`. A currency sign or code around the number is left aside.
- With both `.` and `,`, the last is the decimal mark (`1.234,50`, `1,234.56`). One kind used more than once is a thousands mark (`1.234.567`). Used once before exactly three digits it is a thousands mark (`1.234` is 1234), unless the part before it is `0` (`0.125`). `null` for no number or a negative one.
- A buy price of 0 is no buy price (`pg_supplier_feed_record_values()`): a "No buy price" failed line, the last one kept (#11784).
- `pg_supplier_feed_parse_stock()`: `10+` is 10, `5,00` is 5, `1.000` is 1000, never below 0, text is 0.
- `pg_supplier_feed_net_of_vat($amount, $vat_percent)` for a feed whose prices include VAT.

## How is the selling price worked out?
- `pg_supplier_feed_price($buy, $rule, $rate, $step = 1, $tax = 0.0)`, pure; every amount is in hundredths, whatever the currency: (buy net of VAT × (1 + margin %) + fixed) × rate. `fixed` is in the feed's currency; `rate` is home currency per unit of the feed's currency (1 for the same). 0 when there is no buy price or rate.
- Rounding: `none`, `whole` (nearest whole unit, half up), `90` / `99` (nearest price ending in ,90 or ,99, a tie goes up, never 0 or below). In a shop whose currency has no decimals (`$step` 100) every choice gives the same whole amount: `supplier-feed-whole-units.md`.
- Floor: buy × (1 + `floor_margin` %) at the same rate. A rounded price under it becomes the first price at or above the floor that has the rounding's ending. `pg_supplier_feed_price_parts()` also says whether the floor lifted it (the test pull's "Floor" pill).

## What does the rule do in a shop whose prices include tax?
- Margin, fixed amount and minimum margin work on amounts without tax; the product's tax is put into the price and the floor before the rounding, so 100.00 at 30 % is 154.70 at 19 %, and ,90 is the ending the buyer sees. Without it the 30 % was a margin of 9 %.
- The rate: `pg_supplier_feed_tax_percent($context['tax'], $product)`: the shop's own rate, the product's own or its class's (`pg_product_price_tax_rate()`, `tax_note.php`), 0 for one sold without tax and for a donation, which the cart never taxes. `$context['tax']` is null while the tax is added at the checkout: the price is then the one without tax, as before.
- Pull, draft, reprice after a new exchange rate and test pull all hand it on. Turning the setting on or off moves the prices at the next pull, at once and none held (the held check compares buy prices only); the switch's question says so (#23440). A feed whose buy prices include VAT, with no rate in the feed or on the product, keeps about the same price: nothing takes the VAT out while the setting is off.
- Architect (2026-12-29, agent channel message 12905): no hold and no press for it. The price a feed keeps is the result of its rule, worked out anew at each pull, not a figure somebody wrote; both features first come with 2026.11.0, so no shop on a released version sees a jump, only a beta site can.
- A price written before the tax went in is never taken for one with it: the reprice after a rate change leaves it to the next pull (`supplier-feed-several.md`).
- Test: `tests/supplier_feed_tax_inside_test.php`.

## Which rule applies?
- `pg_supplier_feed_rule_pick($rules, $category, $brand)` on the feed's `rules` JSON: `margin`, `fixed`, `rounding`, `floor_margin`, `specific` (a list of rules with `category` and/or `brand`).
- A specific rule naming both first, then one naming the category, then one naming the brand (names compared without regard to case, Turkish İ/I included); else the feed's own. A specific rule takes from the feed's own what it does not set.

Related: `commerce/supplier-feed-readers.md`.
