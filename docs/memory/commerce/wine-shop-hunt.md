---
name: wine-shop-hunt
description: Bug hunt of a wine shop from the shelf to the door (2026-12-24, PR #20264): bottle, case and mixed case on one stock, vintage, six for five, age, where wine may not go; fixed, read clean, left
module: shipping_forced_methods, order_view
---

## Which story did the hunt walk?
- On a sandbox, by browser, in English and German, at 390 and 1440 px: a wine shop in Germany that sends wine to three countries and glasses to a fourth. One bottle, a case of six and a mixed case are bundles of the same bottles.

## What was fixed?
- Several products that may not go to the address: Express Order named only the last one (all errors stood under one empty field, each replacing the one before) and added that no shipping method delivers to the address. One message a recipient names every product, and no method is asked for (`pg_shipping_refused_names()`, `pg_shipping_refused_text()` in `shipping_forced_methods.php`; `get_shipping_methods()` says the same).
- Dashboard's Stock part counted bundles as well: the bottles of a case were in the pieces and in Stock Value twice. A bundle's stock is worked out from its parts, so the parts alone count.
- ERP, Opening costs asked for the cost of a bundle, and the note under Stock and cost counted it as waiting for one. A bundle is listed only while a cost typed before can be taken away. Stock and cost and the accountant's stock figure leave it out even then (`erp_stock_costed_products()`, #20408): its parts carry the value.
- View Order, the printed order and the packing slip headed form answers with the field's name ("adult: Yes", "first_name:"). They show the question the customer read ("I am 18 or older"), and the name in words when the field is gone (`pg_form_answer_question()`). View Order's Shipping card keeps the name in words (`ui/look-order-screens.md`).
- View Order of an order with checkout form answers drew the footer at the top and scrolled sideways on a phone: `get_submitted_form_content_without_form_fields()` answers a whole table, and a second table stood around it.

## What was right?
- The last nine bottles: a case and four bottles become a case and three, a mixed case is then refused, all from one stock.
- "Six for the price of five" across wines, a contact group's price and a code for the whole order together: cart, order and receipt agree to the cent. Twelve bottles give one free, not two.
- A required check box on the checkout form ("I am 18 or older") is refused by the server when left empty, and stands on the receipt.
- A gift to another country: its message on the packing slip, no price there.

## How does a shop ask the age today?
- A check box on the checkout's billing form (on the receipt, View Order and the printed order) or on its shipping form (on the packing slip too). Nothing tells the carrier that an adult must receive the parcel.

## What stays open?
- An order line keeps the product's code, not its name: after a new vintage is typed into Product Name, old orders, their papers and the return form name the new one. An issued ERP invoice keeps its text.
- Max. Quantity holds for one order: two orders took three bottles each.
- No price per litre; "Requires Product" adds one piece whatever the quantity, so it charges no deposit a bottle; no report counts bottles sold across cases.

## What was not tried?
- A part refund of a case, a bottle sent again and a cancelled tasting place, in the browser: `product-bundle-life-hunt.md`, `event-tickets-returns.md` tell how they work.
- A designed (widget) checkout, a carrier's label, tickets switched on.

Tests: `tests/wine_shop_*_test.php`. Related: [[product-bundle-life-hunt]], [[address-not-shipped-to-hunt]], [[sale-by-weight-hunt]]
