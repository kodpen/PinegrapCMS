---
name: order-pages-query-count
description: Queries of the express order and the cart (designed, classic) with 1 and 40 lines, drawing and saving; the reads kept while they draw (pg_db_keeping()), what stays
module: core, widgets_catalog, shipping_forced_methods
---

## How many queries does an order page make?
- Sandbox, 2026-12-25 (#20810), every statement of the request counted, a signed-out visitor, one recipient with a method, three offers on. Before → after:

| Page | draw, 1 line | draw, 40 lines | save, 1 line | save, 40 lines (20 changed) |
|---|---|---|---|---|
| Express order, designed | 307 → 228 | 582 → 271 | 141 → 142 | 1,576 → 298 |
| Express order, classic | 240 → 207 | 278 → 247 | 102 → 103 | 1,263 → 219 |
| Cart, designed | 177 → 140 | 177 → 142 | 68 → 69 | 1,230 → 186 |
| Cart, classic | 187 → 165 | 186 → 166 | 71 → 72 | 1,193 → 149 |

- A mixed cart of 40 lines (two countries, offers, gift cards, an exemption certificate, product forms, subscriptions), signed in: designed express order 619 → 372, classic 415 → 347, designed cart 259 → 198, classic 274 → 247.

## How are the reads kept?
- `pg_db_keeping($draw)` (`includes/fn/core.php`): inside it `db_value()`, `db_values()`, `db_item()`, `db_items()` and `db_q_rows()` give the same text the answer they had. The designed widgets (`pg_market_cart_drawn()`, the order preview widget too), `get_express_order()` and `get_shopping_cart()` draw inside it.
- A write through the helpers or `db_q()` drops each kept answer that names its table; a lock or a statement that is not plain drops all (a lock leaves countries and states). So a page that saves and then draws shows its save. Outside it nothing is kept: a job sees what others write.
- Where it may stand, the limit of kept answers and the test for raw writes: [[pg-db-keeping]]. `db()` and `db_q()` answers are never kept: a repeated read uses `db_q_rows()`.

## What is read once for all lines?
- `pg_db_keep()` hands an answer in before it is asked: `pg_product_shipping_zones_keep()` (the lines' shipping zones), `_pg_cart_item_forms_keep()` (the designed pages' product forms). The classic express order reads its forms with `cart_form_reads.php`, as the classic cart.

## Why was a save so heavy?
- Each changed line worked out the shipping of its whole recipient, which writes every line of it: 20 changed of 40 were 800 writes, and 20 questions to a carrier with live rates. The three saves now collect the recipients and call `pg_shipping_costs_update()` (`shipping.php`) once after the last line.

## What stays, and why?
- One `UPDATE` a line: the shipping of a recipient, an offer's price on a discounted line, and `update_order_item_taxes()` where the line's tax changed (`checkout-steps-query-count.md`). They are the rest of the growth.
- `base_currency_move` (3 to 7 reads): the guard against a base currency changed by another request reads fresh on purpose.
- The designed express order's 228: the site page around it 61, the price, stock and offer checks 44, texts and lists 34, the shipping section 30, tax and totals 26, address 12, payment 12, the page's row 9. The classic pages' surroundings are 101, their menus and folder rights.
- The classic automatic layout (`get_form_info()`) still asks up to three queries for each product that has a form.

## How is it measured again?
- `SET GLOBAL general_log=1` on the sandbox, one page at a time, the second view of the same cart.

Tests: `tests/db_kept_reads_test.php`.

Related: docs/memory/core/pg-db-keeping.md, docs/memory/commerce/cart-hundred-lines.md, docs/memory/data/designer-page-queries.md, docs/memory/platform/database-answers-slowly.md
