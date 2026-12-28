---
name: prices-with-tax-parts-hunt
description: Bug hunt of prices that include their tax and of a tax named in parts (GST + QST), to the cent (2026-12-28): three faults fixed, what read clean, what was left
module: order_exchange_lines, tax_parts_order, return_exchange_order
---

## Which sums were compared?
- A table worked out by hand, placed as 29 real orders on a sandbox under both rules: three at 9.99, a line discount, a 10 % coupon, an own rate of 10 %, shipping, a bundle, a state tax of 4 + 4.875 %, GST + QST, a buyer outside every zone and one who is exempt.
- Read on the product page, at the cart's totals, the stored order, View Order, the plain-text receipt, the invoice, its PDF and its CSV export, the Tax Report and the VAT report.
- Beside it the same functions ran on several hundred thousand random orders in EUR, JPY and KWD: goods, discount, returns piece by piece, shipping and surcharge, by name.

## What did the hunt's PR fix? (#22446)
- Net sales of the Order Report and `GET /reports/sales`, prices with tax: an exchange of discounted goods took the whole gross discount off the net price, so 180.00 sold came back as 176.00 and 4.00 stayed as sales (`pg_order_exchange_line_amounts()`).
- A currency without decimals with an order discount: `pg_order_tax_lines_settled()` shared the discount in hundredths, so the tax inside shipping and surcharge, by name and in the Tax Report, was 9.40 yen where the invoice said 10. It is shared in the currency's smallest unit.
- An exchange line's tax was `round()` of a float: 6.35 % of 410.00 gave 26.03, the invoice 26.04. It is `pg_tax_apply_rate()`.

## What read clean?
- 3 x 9.99 at 20 % inside: 5.00 tax, 29.97; 8.875 % in two parts: 1.10 + 1.34 = 2.44, and the parts add up to the tax everywhere they are printed.
- With the 10 % coupon over 20 % and 10 % goods: 116.97 with 12.68 of tax on the cart, order and invoice. The invoice prints prices without tax, 118.44 - 11.85 + 10.38, and comes to the order's total.
- The untaxed and the exempt buyer: 8.33 each, 24.99 for three. The tax comes off the unit price, so the sum is not 29.97 less 5.00.
- The switch turned both ways with a cart open: the cart follows, there and back, to the first figures; placed orders keep their own rule in every report.
- One of three pieces back, then the others: the parts come to the order's total. Tax on top, the estimates may be one cent more; the refund form offers no more than is left (`suggested`).

## What was seen and left?
- The shop's own rate with tax zones by state is the oldest zone's, not its own state's: issue #22456.
- With the ERP off and tax on top, goods returned piece by piece came to up to 3 cents less than the total in 2 of 300,000 random orders.
- Not walked: an exchange made on the screen, a product list, a quantity price, the API's order answer, a KWD or JPY order placed on the site.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/tax-named-parts.md, docs/memory/commerce/order-exchange-revenue.md
