---
name: record-screens-measured-large
description: How fast the screens of one record (page, product, contact, order, ERP account, campaign, channel), the pickers, the Site API and the public pages open on a very large site, on MariaDB and MySQL
---

## What was measured, and how?
- 2026-12-26: about 95 screens that open or add one record, 63 lists, 51 Site API calls, 22 site pages. Server time, median of three where it neared a second; the browser's time is one opening on MariaDB.
- Sandbox: PHP 8.6, MariaDB 10.11.14 and MySQL 8.4.6, 128 MB pool each. 50,000 pages, 20,000 products, 60,000 contacts, 120,000 orders, 100,000 forms, 20,000 ERP accounts, 60,000 invoices, 400,000 channel messages, 10,000 events, 6.4 M visit rows.

## What takes more than two seconds?
| Screen | MariaDB | MySQL | Sent | Browser | Issue |
|---|---|---|---|---|---|
| Order Report, 117,000 orders listed | 6.3 | 6.3 | 138 MB | over 70 s | #21489 |
| Site page, 20,000 comments | 2.4 | 2.5 | 26 MB | 9 s | #21490 |
| ERP > Stock, 20,000 products | 0.9 | 1.0 | 15 MB | 25 s | #21491 |
| ERP account, 30,000 movements | 0.8 | 0.9 | 12 MB | 11 s | #21492 |
| Product group, 5,000 products | 0.5 | 0.5 | 9.5 MB | 10 s | #21493 |
| Orders of a contact, 5,000 | 0.5 | 0.4 | 4 MB | 4.6 s | #21494 |
| Edit offer, 20,000 products | 0.6 | 0.6 | 2.3 MB | 6.4 s | #21495 |
| Form list search, no result, 30,000 posts | 2.8 | 3.1 | 43 KB | | #21496 |
| API: reconciliation letter | 2.3 | 2.3 | 94 KB | | #21497 |
| API: `/reports/top-content` | 66 | 4.9 | 2 KB | | with #21392 |
| API: `/reports/pages` | 73 | 5.6 | 12 KB | | with #21392 |

- Known before: Shipping Report 4.5 and 4.6, Profit and loss 3.2 and 3.9, ERP dashboard 1.8 and 2.1 (1,335 of its 1,538 queries are the cost by product of Profit and loss), site search 2.0 and 1.9.
- The site's calendar was mended: `calendar-large-site.md`.

## Which record screens are fast? (MariaDB / MySQL)
- An order of 300 lines 1.4 / 1.9; a submitted form 1.4 / 0.2; a page 0.8 / 0.9; an invoice of 300 lines 0.6 / 0.4; a product 0.5 / 0.5; a user 0.4 / 0.6; a contact with 5,000 orders 0.1 / 0.2; a channel with 200,000 messages 0.6 / 0.4; return, booking, event, menu, campaign profile under 0.3.
- Automatic messages, Volunteers and Applications 0.1 to 0.3. Privacy centre 1.2 / 1.6, finished campaigns 1.5 / 1.5.
- Slow on MySQL alone: Stock history 1.7 (MariaDB 0.1), its count over 500,000 rows.
- Site API: every other call that answered took 0.4 s or less on both.

## What do the pickers send?
- Options: Edit page 12,100 (1.7 MB), Add ERP receipt 20,000 accounts (1.2 MB, 1.9 s in the browser), Edit product 5,000, Add purchase order 4,300, Edit product group 2,900, Add short link 2,000.

## And the "most read" lists?
- 30,000 posts with 120 days of daily views, 3.6 M rows in `submitted_form_view_stats`. A designed list ordered by recent views: the one query 0.6 / 0.9 s for 7 days, 0.8 / 0.8 for 180; by all-time views or comments 0.1.
- The classic Form View Directory, most viewed of 90 days: 1.4 / 1.2 s, 167 queries, one of them over all posts. It is one subquery a post, inside one query, not a query a post.

## Which traps did the seed hold?
- A category of its own for each blog post: the list then took 11 s, with twelve categories 1.1. The loop copies the values met so far for each record; 4,000 different values took 1.9 s.
- Two thirds of the invoices open: Aging sent 15 MB, with one in twenty open 1.5 MB.
- No order with a ship date: the Shipping Report prints every product. Its row count here says nothing.

Related: docs/memory/ui/calendar-large-site.md, docs/memory/ui/site-grown-large-hunt.md
