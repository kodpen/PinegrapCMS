---
name: pg-db-keeping
description: pg_db_keeping() keeps the answers of repeated reads while a page draws, pg_db_not_keeping() stops it for work on stock or money: where each may stand, the places, the limit of 500, what the tests see
module: core
---

## Where may pg_db_keeping() stand?
- A page's drawing keeps answers; work that writes what stock or money rests on keeps none.
- Only around the drawing of one page a person opens, the save of that same request included. Never in a job, a cron pass, a webhook or payment message, order completion, an import or export, a flow, an API route that writes, or a loop over records that a page does not bound.
- A helper may keep its own run of reads of settings tables (zones, countries, states) when nothing is written and no other code is called inside; never a read of an order, a stock, a price or a code.
- Inside it every write goes through the db helpers or `db_q()`; a raw `mysqli_query()` write is a fault.
- Nothing kept outlives the request or is shared between visitors.
- Until it has been in one release, a new place asks the architect first, with its query counts before and after and the proof of the same output.

## What runs with nothing kept?
- A function that writes stock, money, a code's use, a gift card or a held seat is, whole, one `return pg_db_not_keeping(function () { … });`, whoever calls it. What was kept is dropped, also after it.
- An order completes outside the kept reads: `pg_order_complete_from_payment()`, `pg_order_under_payment()`. Then `pg_stock_hold_release()`, `pg_credit_checkout_sync()`, `pg_order_gift_cards_refresh()`, `pg_cart_link_reset_billing()`, `pg_cart_take_ended_gift_cards()`, `pg_base_move_order_cards_rate()`, `pg_base_move_catalogue_cart()`, `_eo_hosted_card_html()`.
- Kept on purpose: the cart's own prices, taxes, offers and shipping. They are the drawing, and the checkout works them out again.
- Read-ahead for the lines goes after such a call, or each line asks again. The nine cost a page of 40 lines 6 to 18 queries.

## Which places use pg_db_keeping()?
- `get_express_order()`, `get_shopping_cart()`, `pg_market_cart_drawn()` (`designer.php`: cart, express order, shipping method widget).
- Helpers: `get_valid_zones()`, `pg_shipping_refused_names()`, `pg_products_for_destination()` (the shipping method step); the first two also run in the checkout's saves.

## How was the limit chosen?
- Past `PG_DB_KEPT_MAX` (500) questions nothing more is kept; same output, no error. Most held at once, sandbox 2026-12-25, every line another product, offers on (serialized size):

| Page | 40 lines | 40 mixed | 100 mixed |
|---|---|---|---|
| Express order, designed | 87 (100 KB) | 93 (131 KB) | 147 (250 KB) |
| Express order, classic | 34 (19 KB) | 46 (157 KB) | 58 (300 KB) |
| Cart, designed | 60 (113 KB) | 85 (164 KB) | 115 (377 KB) |
| Cart, classic | 39 (100 KB) | 55 (133 KB) | 67 (297 KB) |

## What does tests/db_kept_raw_writes_test.php see?
- It follows the calls by name from each kept draw and fails on a raw write, on a write to a stock, card, code, seat or subscription table outside `pg_db_not_keeping()`, and on a new place or wrapped function its lists do not name.
- Not seen: a function called by a variable name, a constructor, an included file's code outside a function, a table's name put together, a trigger.

Tests: also `tests/db_kept_reads_test.php`.

Related: docs/memory/commerce/order-pages-query-count.md
