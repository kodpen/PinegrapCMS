---
name: large-site-before-release-hunt
description: Bug hunt of a large site before the release (PR #23194): the code of 24 December beside today's on one database; what was slow and fixed, what reads clean, what was left
---

Measured on MariaDB 10.11 with a 128 MB buffer pool: 20,000 products, 60,000 contacts, 120,000 orders, 40,000 comments, 20,000 submissions of 13 answers, 47,000 invoices, 12,000 opening lines, 119,000 stock moves.

## What was slow, and why (PR #23194)?
| Page | 24 December | before | now |
|---|---|---|---|
| Catalog page and shop search | 0.5 s | 6.0 s | 0.2 s |
| ERP dashboard (and its API) | 0.56 s | 1.55 s | 1.2 s |
| ERP > Delivery notes | 1.6 s | 1.6 s | 0.11 s |
| Comments, a word not found | out of memory | 1.9 s | 1.1 s |
| Orders, all years, Shipped / Delivered | 5–6.5 s | 3.7 / 3.0 s | 2.0 / 1.8 s |

- Catalog: `pg_unit_price_products()` is asked product by product and walked over every product known, each time. It looks at the ids it was asked for.
- Dashboard: `erp_opening_lines_joined()` ran once for each direction of the aging. `$open_rows` is joined once; `erp_openings_left()` still gets the documents without the lines.
- Delivery notes: MariaDB reads a whole table for a correlated `EXISTS`. `(SELECT 1 … LIMIT 1) IS NOT NULL` stays with the order. MySQL 8.0 is quick with both.
- Comments: `COALESCE(NULLIF(x, ''), y)` works out a costly `x` more than once. `pg_comment_subject_sql()` gives NULL itself for no subject.
- Orders: the currency question asked each order's lines first; `pg_order_page_list_other_currency_sql()` asks the currency first.
- Old and new answers were compared on MariaDB and MySQL 8.0: same rows, order and sums. Test: `tests/large_site_lists_test.php`.

## How do I find a loop like the unit price's?
- Count the work, not the queries: it asked no query too many. Ask the function 3,000 times with 100 and with 20,000 rows known; the time of one ask must not follow what is known.

## What was left?
- #23246: ERP > Profit and loss, 1.9 s, 466 queries in lists of 500 ids.
- #23247: an Orders search over all years, 3 to 4 s; the first line's product and the parcels are subqueries read twice an order.
- #23248: the count under Shipped and Delivered over all years, 1.15 s, now 0.65 (`commerce/shipped-delivered-count-speed.md`).
- Exports of all rows, 5 s for 20,000 products or 40,000 comments, 10 s for 60,000 contacts (21 s before).

## What does the phone search of Submitted Forms cost (#23097)?
- A word as before (0.5 s, `988` 0.9 s); a phone number 1.2 s, found with or without its spaces, where it took 0.5 to 0.7 s and missed one typed otherwise.

## What reads clean?
- Every other menu screen and list, first and late page, search and filter: as before or under 0.3 s. View Order 0.15 s, welcome 0.2 s, the menu's counts 0.05 to 0.11 s.
- The site: home 0.09 s, group 0.08, product 0.12, cart 0.10, checkout 0.32, My Account 0.14, an order's page 0.11, search 0.65 s.
- The hourly jobs: as before. `erp_order_profit_job` fills 120,000 orders over several runs; recurring payments 10 s.

Related: docs/memory/ui/site-grown-large-hunt.md, docs/memory/commerce/fifty-thousand-orders-hunt.md, docs/memory/ui/panel-lists-measured-large.md
