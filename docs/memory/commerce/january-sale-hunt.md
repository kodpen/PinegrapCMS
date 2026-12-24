---
name: january-sale-hunt
description: Bug hunt of a shop's January sale (2026-12-24, #20279): prices lowered, a 30% offer at midnight, a second market, what stacks, a return in February, the day after, the figures
module: widgets_express_order
---

## What was walked?
- A sandbox with its clock moved (site in Berlin, server in UTC): 800 variants in 200 sets, base EUR and a market in PLN rounded to .99; 30% off a group of 200, 25% off one variant, 20% off about 500 prices by Modify Selected, free shipping from an amount, a code for 10%, 15% from three pieces. Classic pages and the Marketplace template, English and German.

## What was fixed?
- Designed checkout in a market: the page's script converted the total at the page's rate, though a market's cart is kept in the currency it is printed in. A total of zł1,454.28 read zł6,253.40 as soon as the script redrew it. `_eo_render_widget_js()` and `_eo_installment_sync_js()` take the rate 1 while `pg_order_display()` is in force, as the classic script does. The posted total and the charge were right.

## What read clean (tried)?
- At 00:01 the product page, its structured data, lists, a cart from 23:50, a checkout opened at 23:50, the price history and the Google feed name the sale; the feed carries the sale's dates.
- The lowest price of 30 days is the price before the sale; a variant that is not on sale shows no old price.
- Product offers, a volume price, a code, a gift card and free shipping together: the cart, checkout, receipt and order screen add up to the same total.
- One piece in five carts: sold once, the others read why it left their order.
- A sale ended two days early by its end date: every price is back at midnight and the history has one row for the start and one for the end.
- A return in February is worked out from the order's own prices less the code's share.
- Sales by offer, the orders list's total and the sum by hand agree, a PLN order at its own rate.

## What was left?
- Lists and structured data of the designed catalogue in a market print the converted base price: #18974.
- The designed order page names no offer and prints "Discount" 0.00 for an order of product discounts: #20305.
- On the designed checkout the free shipping offer is named only once a shipping method is stored on the order.
- No product has a dated price: 500 prices are lowered by hand at midnight, or by an offer. No page can be looked at as of tomorrow.

## What was not walked?
- A campaign e-mail with prices, the order e-mails (no mail service), the API, a customer's agreed price, a page served by the page cache (the shop's pages are not cacheable), the orders export, a payment service.

Tests: `tests/express_order_summary_rows_test.php`.
Related: docs/memory/commerce/one-day-sale-hunt.md, docs/memory/commerce/market-cart.md
