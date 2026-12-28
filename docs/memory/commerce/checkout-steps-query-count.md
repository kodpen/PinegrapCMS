---
name: checkout-steps-query-count
description: Queries, CPU and time of the shipping method step, the order preview, the receipt and View Order with 1 and 45 lines; what is asked once for the order, when a line's tax is written, what still grows
module: ecommerce, product_form_pieces, widgets_shipping_method
---

## What is asked once for all lines?
- Which products may go to the address: `pg_products_for_destination()` (`ecommerce.php`), product id => yes or no, for the shipping method step in both layouts and its designed widget. It keeps its own reads of the zone tables (`core/pg-db-keeping.md`). `validate_product_for_destination()` is for one product.
- What was answered on the lines' product forms: `pg_product_form_order_answered()`, handed to `pg_product_form_order_pieces()` as its fourth value by the receipt and View Order. The plain text receipt of the mail asks a line at a time.

## When does update_order_item_taxes() write a line?
- When its row holds another tax, rate, country or reason for no tax than the one just worked out, or still a unit tax (`pg_order_line_tax_held()`, exact, NULL is a difference). Before, every view of the order preview and the express order wrote every line.
- The amounts, their rounding and the order of the steps are the same; so are the rows afterwards, compared after a new cart, a moved address, a changed quantity and an exempt order.

## What do the pages cost?
- Sandbox, 2026-12-25, PHP 8.3 with OPcache, signed out, median of 5, the second view of one order, before → after. CPU and peak memory (2.1 to 2.5 MB) do not change but on the shipping step.

| Page | 1 line | 45 lines | CPU ms, 45 | Time ms, 45 |
|---|---|---|---|---|
| Shipping method, layout | 147 → 147 | 367 → 147 | 22 → 18 | 53 → 36 |
| Shipping method, system | 144 → 144 | 364 → 144 | 21 → 17 | 53 → 34 |
| Order preview, layout | 179 → 178 | 223 → 178 | 19 → 20 | 40 → 42 |
| Order preview, system | 175 → 174 | 219 → 174 | 19 → 17 | 39 → 37 |
| Receipt, layout | 136 → 136 | 180 → 136 | 17 → 18 | 38 → 37 |
| Receipt, system | 132 → 132 | 176 → 132 | 17 → 17 | 38 → 36 |
| View Order, signed in | 196 → 196 | 240 → 196 | 21 → 20 | 52 → 49 |
| Express order, 45 mixed lines | | 274 → 229 | | |

- A signed-in customer adds about 50 queries.

## What still grows with the lines?
- A line with a product form: one read a form in a layout, three in the system layout, on the preview, the receipt and View Order (`get_form_review_info()`, `get_submitted_product_form_content_with_form_fields()`).
- A discounted line of a placed order: one read of `product_price_history` for the price before the discount.
- The first view after an address or the cart changed writes each line whose tax changed.

Tests: `tests/order_pages_read_once_test.php`.

Related: docs/memory/commerce/order-pages-query-count.md, docs/memory/commerce/product-tax-rate.md, docs/memory/core/pg-db-keeping.md
