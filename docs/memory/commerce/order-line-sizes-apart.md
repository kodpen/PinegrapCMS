---
name: order-line-sizes-apart
description: Two sizes of one product in an order have one name: the withdrawal page, its receipt, the return request and the return mails add the product's code, and only then
module: order_line_apart
---

## When does a buyer see a code after a product's name?
- When another product of the same order has the same name: "Wall paint (PAINT-10)" and "Wall paint (PAINT-25)". The sizes of a set share `short_description`, so the withdrawal page offered two boxes with one name and the receipt did not say which tin it was about (PR #23369).
- A name that stands once stays without a code, also when it is on two lines of one product.
- The order page and its mails have a column for the code already; the panel's return screen shows it under the name.

## Which functions?
- `pg_order_line_apart_codes($line_ids)` (`includes/fn/order_line_apart.php`): line id => code, one query for all; `pg_order_line_apart_name($name, $code)` joins the two. The module is loaded only where lines are named, not in every request.
- The code is joined after the translation: `pg_tr_data_text()` looks up the whole text and would not find a name with a code in it.
- Readers: `pg_withdrawal_line_names()`, and in `returns.php` the key `apart` of `pg_return_order_lines()` and `pg_return_items_of()`.

Tests: `tests/order_line_apart_test.php`. Related: docs/memory/commerce/order-line-product-title.md, docs/memory/commerce/withdrawal-page.md
