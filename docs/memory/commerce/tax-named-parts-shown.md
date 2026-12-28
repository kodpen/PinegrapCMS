---
name: tax-named-parts-shown
description: Where an order's named taxes are printed (GST 5 %, QST 9.975 %), one line a name in place of the tax line, what they add up to, which places keep one line, the export's and the API's tax_lines
module: tax_parts_lines
---

## Who works out the lines a page prints?
- `includes/fn/tax_parts_lines.php`, loaded where a tax is printed: `pg_order_tax_lines($order_id, $tax, $discount)` for one order (`$discount` only while it is an open cart), `pg_orders_tax_lines($ids)` for a list, `pg_cart_tax_lines()` for the cart page before the checkout.
- `$tax` is the figure the page prints. The lines come to it to the last minor unit, after the order discount and in whole units in a currency without decimals. An empty list means: print the one line as before.
- A placed order prints the names and rates of its own rows. The cart page splits its estimate over the zone the estimate is taken in; it gives the same lines as the checkout.

## How do they stand on the page?
- In a table the page builds itself (classic pages, plain text mail, printed order, order summary, View Order): `pg_tax_rows()`, a row a name, then the "Tax" row when there are two or more. One name takes the place of "Tax".
- Where the label belongs to a template (`^^__order_tax^^`, `^^__cart_tax^^`, `$tax_info` of a site's own layout): `pg_tax_lines_html()`, small lines under the amount, so no template changes. The express order's script draws the same lines (`tax_lines` of `eo_tax_totals`): change both together.
- `min-width: 9em` on those lines keeps a name of 50 letters readable in a totals column as narrow as its amounts.

## What do they say in special cases?
- Prices that hold their tax: each row says "included" as the total does; small lines leave the word to the total above them.
- An order without tax: the one line with 0. A partly exempt order: the names of its taxed lines.
- Goods of a zone without names beside named ones: a last line "Other tax" with its rate. `pg_tax_part_name()` alone writes that name, in the language of the text being printed.
- A product with a rate of its own has lines of its own ("CGST 6%" beside "CGST 9%").
- The tax inside a shipping charge or surcharge is in no line: it is in that charge's figure and not in `orders.tax`.
- A refund changes no line: they say what was charged.

## The export and the API?
- Orders export: a last column `tax_lines` ("GST 5%: 5.00; QST 9.975%: 9.98") on orders and lines, only when an order of the file has names. A line's cell is its tax after the discount, as its `tax` column is.
- `tax_lines` (`name`, `rate`, `amount`) on the order of `/orders`, `/orders/{id}` and the buyer's own order, and on its lines. The order's come to `totals.tax`, a line's to the line's `tax`, which is before the discount. `name` stays null for "Other tax" on purpose: a program must not read a translated word as a tax's name.

## Which places keep one figure?
- The recurring charges by period (a renewal's own order names its taxes), the counter sale's screen (its printed order names them), `^^tax^^` of the legal documents (an amount inside the shop's own sentence), order reports and lists, the assistant's flow field, analytics and Mailchimp (one number by their own format), Xero, QuickBooks and Paraşüt, and the designer's sample order.

## What does it cost?
- One query a page without names; with names four, seven on the cart page, at any number of lines. The export: one more without names, four for 40 orders with them (MariaDB, PR #20904).

Tests: `tests/tax_parts_lines_test.php`.

Related: docs/memory/commerce/tax-named-parts.md, docs/memory/commerce/tax-named-parts-doors.md, docs/memory/commerce/prices-with-tax-papers.md, docs/memory/commerce/cart-tax-estimate.md
