---
name: optician-hunt
description: Bug hunt of an optician with an online shop (2026-12-25): the gift card line and pickup place of the designed order page, a refunded product on the pick list; what read clean, what was left
module: widgets_lists_order, pick_waves
---

## What was walked?
- A new site in Ireland (euro, 23 % and 0 %) with the Pharmacy template on a sandbox: a free eye test booked and moved, a frame with a product form of 14 answers per pair, lenses and coating as products of their own, sunglasses, contact lenses every three months; a pickup, two returns, a company's gift cards, the buyer's pages in German, a reminder after two years.

## What was fixed?
- The designed order page and the receipt e-mail of every design template printed 300.00, 5.00 of shipping and a total of 155.00 with no word of the gift card of 150.00. `pg_ov_add_gift_card_row()` puts a "Gift card" line under the last figure while the page is drawn, a copy of that figure's own line, shown only where a card paid. The stored design is not written; a design that names `gift_card_discount` itself, or has no figure beside the total, is left alone.
- The designed order page named a pickup's method without its place: `__shipping_method` is now `pg_ov_shipping_method_text()` (`stock-locations-pickup.md`).
- Pick waves and the printed pick list said "Refunded before sending, not picked: × 1" without the product's name, and wrote a PHP warning for every line: `pg_pick_wave_lines()` read a name nothing set.

## What read clean?
- The 14 answers, a "0", "+1.25", quotes and `<` among them, are the same in the cart, the checkout, the order page, the receipt, View Order, Print Order, the packing slip, Pack and the export; a value corrected in the cart is the one everywhere; two pairs on one line keep their answers apart.
- The invoice in the company's name with its VAT number, "Settled by gift card"; 23 % on the sunglasses alone; one of two returned: 110.69 back, one in stock again; an unfit frame stays out of the stock.
- The recall group (Came for a service, Last visit not in the last 730 days, no booking ahead) with a "joined a group" campaign: one e-mail an address, none without the opt-in, none for a contact deleted while the e-mail waited.

## What was left?
- The templates' receipt e-mail names neither the shipping method nor the pickup place, and the first "Order Shipped" e-mail says "has been shipped" to who collects. `^^pickup_place^^` is filled for a campaign profile only, not for a flow, so a profile that uses it is not made a flow.
- The invoice and the pick list do not print the answers; Pack and the packing slip do.
- The orders CSV guards a signed answer as text (`'-2.50`); Export to Excel does not.
- Not walked: a card payment, the renewal of the lenses, a text message, a deposit at the counter.

Tests: `tests/optician_hunt_test.php`.

Related: docs/memory/commerce/practice-two-months-hunt.md, docs/memory/commerce/personalised-goods-hunt.md, docs/memory/commerce/pick-pack-refunded.md
