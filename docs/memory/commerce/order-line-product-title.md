---
name: order-line-product-title
description: An order line keeps the product's name as the buyer saw it when the order was placed (order_items.product_title); which function reads a line's name, who writes it, what an older line shows
module: order_line_title
---

## Which name does an order line show?
- `order_items.product_title`, the name the buyer saw, in the language of the order. Empty (a line from before the column): the product's name of today; the product gone: the code, `order_items.product_name`.
- Owner (2026-12-25), poll 504: yes, on new orders only (`workflow/decisions-made-schema-112.md`). Older lines are not filled.
- Symptom before (#20468): a renamed product (a new vintage) changed what an old order said was sold.

## What does a query read?
- `pg_order_line_title_sql($line, $product)` takes the place of `products.short_description`, for a reader that prints the code itself. `pg_order_line_name_sql()` falls back to the code too. Both answer as before on a site without the column. A file that calls them requires `includes/fn/order_line_title.php` itself; `functions.php` does not load it. A page without `core.php` (`get_file.php`) says itself whether the column is there (`$ready`).
- `tests/order_line_title_test.php` fails when a new query over `order_items` reads `short_description` itself. Its list names the places that may: a cart, and what is about a product, not a line (best sellers, View Shipping Report, Google Analytics, Mailchimp's product records).

## When is the title written?
- When the order is placed, by `pg_order_line_titles_keep($order_id)`, on lines that have none. A cart's line has none and follows the catalogue.
- `pg_order_complete()`: the checkout, a payment service's message, a form's fee, a booking's deposit, a subscription's renewal (the name at the renewal). It holds the order's language.
- `pg_local_order_complete()`: Add Local Order, the counter, `POST /orders`, the MCP tool.
- `mp_order_write()`: a marketplace's order keeps the listing's name the marketplace sent, else the product's.
- A new writer of `order_items` calls it or ends in one of these; the test lists the writers.
- `pg_order_line_title_cut()` cuts at 255 characters, never inside one.
- No screen changes the product of a placed order's line or adds a line to it, and an exchange writes no line: it is a new order.

## What does the API say?
- `GET /orders/{id}`: `items[].product_title`, the name shown; `name` stays the code. `POST /orders` takes `product_title` on an item; empty means the product's name now. A product sent twice is one line under the first name given.

## What stays today's name?
- A product with no name leaves the title empty: the line shows its code until the product is named.

## Which name does a part of a sold bundle show?
- `order_item_components.product_title`, written once by `pg_bundle_take_stock()` at the sale, in the order's language; a rename or a deletion leaves it. Empty (sold before the column): today's name, else the code, else "A removed product".
- `pg_order_part_title_sql()` reads it, `pg_order_part_name()` makes the text for every screen, paper, mail and API answer. A test fails when a query over `order_item_components` reads `products.short_description` itself.
- It is a product's name, never a buyer's text: an erasure leaves it.

Related: docs/memory/commerce/product-name-label.md, docs/memory/commerce/subscriptions-product-name.md
