---
name: prices-with-tax-cart
description: "Prices include tax" (plan shop-prices-with-tax) in the cart and the checkout: tax said, not added; the price of a buyer who pays none; the order's mark; who still reads it as before
module: cart_tax_inside
---

## What does a cart cost when the shop's prices include tax?
- The lines less the order discount plus the fees. The tax is worked out of the lines and said ("$21.10 included" beside the template's own tax label), never added: `pg_order_tax_added($include, $tax)`.
- With the setting off (no config_text row `ecommerce_prices_include_tax`) every figure is what it was: `tests/cart_tax_inside_test.php` holds the figures of nine carts recorded before the change.

## Which rule does an order follow?
- `pg_order_include_tax($order_id)` answers from `orders.prices_include_tax`, for an open cart and a placed order alike. Nothing that sums an order asks the setting itself.
- `pg_cart_tax_rule_follow()`, in the price pass (`update_order_item_prices()`), brings an open cart's row to the setting and has the buyer told once that the total moved (`pg_cart_tax_rule_notices()`, shown with the changed-price notices). A cart not priced yet, or with nothing taxed in it, is told nothing.
- `submit_order.php` reads the rule once after its tax pass and writes it with the final figures. A column missing from `pg_order_complete_columns()` makes `pg_order_complete_query()` refuse the whole completion.

## What does a buyer who pays no tax pay for a line?
- The unit price without the shop's own rate for that product, written to the line. No tax: the exempt box, a reverse-charged line, an address in no zone and no listed country, a zone of 0. A line whose address is not known yet keeps the typed price.
- `update_order_item_taxes()` calls `pg_cart_prices_settle()` first, with the addresses it was handed: it runs the price and offer passes again when a line changed sides, and the typed price comes back when the buyer pays tax again.
- The lines sold without tax are kept in the session (`untaxed_lines`: rate and typed price), so this change is not told as a changed price (`pg_cart_line_price_was()`).
- "$21.10 of tax taken out" is `pg_cart_tax_taken_out_html()`, under the tax, or under the last figure of a cart page that prints no tax.

## What do offers, the minimum order and free shipping compare with?
- The lines as the order holds them: an untaxed buyer's are the lower ones. The offer passes read a line through `pg_cart_line_offer_row()`, member prices through `pg_cart_line_member_price()`; a fixed discount stays as typed.

## What must a new cart total do?
- Hand `$include` (last argument) to `pg_order_charged_tax()`, `pg_order_line_charged_taxes()`, `pg_order_line_taxes()`, `pg_cart_estimate_tax()` and the gift card part; left out it means 0, tax on top.
- Classic pages sum in units, not hundredths: `pg_order_tax_added()` casts to a whole number, so they add `pg_order_include_tax(…) ? 0 : $tax`.
- The checkout's live totals change the summary; the prices beside the lines follow at the next page load.

## Who still adds the tax of a placed order?
- The papers (`prices-with-tax-papers.md`), the counter sale, `POST /orders`, renewals and payment baskets (`prices-with-tax-doors.md`), the ERP and the reports (`erp/prices-with-tax-books.md`) follow it. Until the rest land nobody may switch the setting on by hand.

Related: docs/memory/commerce/prices-with-tax-rule.md, docs/memory/plans/shop-prices-with-tax-rules.md, docs/memory/commerce/cart-tax-estimate.md
