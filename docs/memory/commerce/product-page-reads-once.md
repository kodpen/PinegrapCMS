---
name: product-page-reads-once
description: The designed product page reads its offers, its product and its comments once a page: pg_page_drawing(), pg_page_read(), what drops a kept answer, queries before and after
module: core, ecommerce, widgets_catalog, widgets_comments
---

## What did a designed product page ask twice?
- Sandbox, 2026-12-25 (#21054): the Online Store template, a variant group of 45, five offers (two compete under one code), 14 reviews and 14 questions with answers, every statement counted.

| Visitor | group page | one variant | another product |
|---|---|---|---|
| Signed out | 243 → 169 | 236 → 166 | 244 → 175 |
| Signed out, with a cart | 255 → 203 | 248 → 200 | 254 → 207 |
| Customer with agreed prices | 305 → 254 | 296 → 251 | 304 → 260 |
| Staff | 269 → 219 | 257 → 216 | 261 → 222 |

- The group page's median time: signed out 113 → 79 ms (about 19 of them the menu link prefetch, `speculation-prefetch-left-out.md`), a customer 101 → 92, staff 104 → 92.
- The HTML was the same in 210 page views (second currency and language too) but for tokens, captcha, random ids and clocks.
- The three readers of the offers: the product, the products beside it, the structured data. The page's layout, its components and its comment settings: three times each. The product behind the address, its pictures, its groups, the thread's product: two to six times.

## How is an answer kept?
- `get_page.php` draws the page a visitor asked for inside `pg_page_drawing()` (`includes/fn/core.php`). There a read that names itself is worked out once: `pg_page_read($text, $read)`, or `db_page_value()`, `db_page_item()`, `db_page_items()` in place of `db_value()` and the others. Every other read runs as often as it is asked.
- It is not `pg_db_keeping()`, which keeps every read inside it and stands around an order page's drawing only.
- A page a job, an e-mail, the SEO score or the designer's Preview draws is outside it and keeps nothing.

## When does a kept answer fall?
- At a write through the helpers or `db_q()` to a table its text names, and at a lock or a statement that is not plain. So the text of `pg_page_read()` names every table the answer comes from, and whatever else it depends on (the account, the order, the offer code).
- An answer worked out around a write is not kept. A raw `mysqli_query()` write is not seen.
- Nothing is kept past the request, so nothing crosses to another visitor.

## Where is `core.php` not loaded?
- `get_file.php` runs without `functions.php`, and its sign-in answer (`includes/file_sign_in.php`) loads `seo.php`, `designer.php` and `widgets.php`: it carries plain stand-ins for `db_page_value()` and `db_page_items()`. A `db_page_*()` read added to another function that answer reaches needs one too.

## Why do the offers need one reading for a plain visitor?
- `pg_page_offer_prices()` (`ecommerce.php`): a visitor with no account, no cart and no offer code sees the prices everybody gets, so `get_discounted_product_prices(false)` serves the page and its structured data. Anyone else has two readings, their own and everybody's.

## What still repeats?
- Signed out 6 statements: inside one reading of the offers (two offers of one rule), the page's layout and id read outside the kept answers, and the page cache's number.
- A customer: the rights on folders, walked for each comments widget (#20932), and the second reading of the offers.

Tests: `tests/page_reads_once_test.php`.

Related: docs/memory/commerce/order-pages-query-count.md, docs/memory/data/designer-page-queries.md, docs/memory/platform/speculation-prefetch-left-out.md
