---
name: pg-db-keeping
description: pg_db_keeping() keeps the answers of repeated reads while a page draws: where it may stand, the places that use it, the limit of 500 kept answers and its figures, what the raw write test sees
module: core
---

## Where may pg_db_keeping() stand?
- Only around the drawing of one page a person opens, the save of that same request included. Never in a job, a cron pass, a webhook or payment message, order completion, an import or export, a flow, an API route that writes, or a loop over records that a page does not bound.
- Never around code that reads what another request can change in between and then writes by it: stock, money, a one-use code, a held seat or slot, a counter. Those read under their lock, which drops what is kept, or outside it.
- Inside it every write goes through the db helpers or `db_q()`. A raw `mysqli_query()` write is a fault: the kept answers would not see it.
- Nothing kept outlives the request, and no answer is ever shared between visitors.
- Past `PG_DB_KEPT_MAX` questions nothing more is kept; a read then asks the database, with the same output and no error.
- Until the function has been in one release, a new place asks the architect first, with its query counts before and after and the proof of the same output.

## Which places use it?
- Pages: `get_express_order()`, `get_shopping_cart()`, and `pg_market_cart_drawn()` (`market_cart.php`), which `designer.php` calls for the cart, the express order and the shipping method widget.
- Two helpers keep only their own run of reads of the shipping zones and write nothing inside: `get_valid_zones()` (`ecommerce.php`) and `pg_shipping_refused_names()` (`shipping_forced_methods.php`). They also run outside a drawing: in the checkout's saves, `submit_order.php`'s shipping check before the payment and the panel action `get_shipping_methods`.

## How was the limit chosen?
- `PG_DB_KEPT_MAX` = 500 questions. Sandbox, 2026-12-25, every line another product, offers on; the most held at once (serialized size):

| Page | 40 lines, one recipient | 40 mixed lines | 100 mixed lines |
|---|---|---|---|
| Express order, designed | 134 (337 KB) | 140 (372 KB) | 194 (573 KB) |
| Express order, classic | 73 (148 KB) | 91 (179 KB) | 103 (336 KB) |
| Cart, designed | 59 (103 KB) | 84 (155 KB) | 114 (356 KB) |
| Cart, classic | 40 (90 KB) | 56 (125 KB) | 68 (277 KB) |

- Mixed: two recipients in two countries, product forms, gift cards, subscriptions, donations.
- With the limit at 10 the four pages printed the same HTML (tokens, times and the captcha masked).

## What does the raw write test see?
- `tests/db_kept_raw_writes_test.php` follows the calls by name from each kept draw (about 3,200 functions) and fails on a statement handed to mysqli itself that writes, or whose text it cannot find in the function. It also fails when a new place calls `pg_db_keeping()`: name its draw in the test's list.
- A new function that hands on a statement it was given is a fault until it calls `pg_db_kept_drop()` or stands in the test's list with a reason.
- What it cannot see: a function called by a variable name or a name put together, a class's constructor, code of an included file outside a function, a statement run through a wrapper of its own, and a write inside the database (a trigger).
- What it does not follow: `output_error()` and `error()` (the request ends), `get_page_content()` (another page, for a mail) and `pg_order_complete_from_payment()`.
- What it found when it was written: `log_activity()` cleared old log rows with a raw `DELETE`; it uses `db_q()` now.

Tests: `tests/db_kept_reads_test.php`, `tests/db_kept_raw_writes_test.php`.

Related: docs/memory/commerce/order-pages-query-count.md
