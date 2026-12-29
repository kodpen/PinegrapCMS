---
name: fifty-thousand-orders-hunt
description: Bug hunt of a shop with 50,000 orders, 30,000 contacts and 5,000 products: seconds, memory and queries of the order screens, reports, exports and bulk actions; what was fixed, what reads clean
module: contact_duplicates
---

Hunt of 2026-12-28, #22988: a sandbox with 50,000 orders (48,572 complete), 30,000 contacts, 5,000 products, one contact with 2,000 orders; MariaDB 10.11, panel memory 256 MB, no ERP.

## Why did Cancel Selected stop half way?
- 9,900 orders ran into PHP's time limit: a blank HTTP 500 after 127 s with about 7,700 cancelled, and no word on the rest. The bulk branch of `view_orders.php` now calls `pg_time_limit(0)` and `pg_ignore_user_abort(true)`: 139 s, every order cancelled, the notice shown.
- On Linux the limit counts PHP's own time, not the database's, so a run passes the limit's seconds on the clock before it stops.
- The bulk actions of `edit_contacts.php` and `edit_products.php`, and Merge and Delete Contacts in `view_contacts.php`, had the same exposure (10–40 s here) and got the same two calls. `tests/bulk_actions_run_whole_test.php` looks for them.
- A web server's own limit (a proxy's or FastCGI's timeout) is not lifted by this and was not tried.

## How many rows does All Duplicate Contacts print?
- 2,000 a page, whole groups (`ui/contact-list-duplicates-view.md`). Before, it printed all: 6,000 took 0.98 s, 20 MB of page and 152 MB; 12,000 ended in HTTP 500, out of memory. After: 12,000 in 0.46 s and 63 MB, 29,000 in 0.52 s and 81 MB.
- Its Export this view to Excel failed at every size, since the screen never answered the ticket (`ui/list-view-export-printed.md`).

## What was left?
- An Orders search over all years took 3 to 4 s with 120,000 orders, now 0.5 to 1.5 s (`orders-search-speed.md`). `pg_list_table_page()` counts only when the first batch has a next one.

## What reads clean, in seconds?
- Dashboard 0.07, its cards up to 0.81. Orders of a month 0.19, a year 0.49, all 0.65; each advanced filter alone up to 1.11, its late parts (figures, summary, counts) up to 1.34 (Shipping Status: shipped). Search that finds something 0.7–1.3.
- An order 0.16, a contact 0.05, the 2,000 orders of a contact 0.03, products 0.10; other commerce lists up to 0.13.
- Order Report of a year 0.39, all with every order listed 0.67; Tax Report of a quarter 0.33, a year 1.41, its CSV the same; One-Stop Shop Report 0.22; Customer Report 0.02.
- Exports are whole: 48,572 orders in one CSV 5–11 s, 26 MB, 60,362 queries (one or more an order); in several files 6–8 s; Export this view of 38,954 orders 6 s, 30,000 contacts 3.7 s; Paraşüt with 9,900 orders 6.4 s.
- Bulk with about 9,900 rows, all complete: delete orders 59 s, mark as shipped 40 s, remove card data 0.3 s, delete contacts 12 s, organize contacts 11 s; prices of 4,900 products 9 s. Delete Contacts over 30,000 31 s; Merge Contacts of 6,000 pairs 40 s, 282,000 queries, 130 MB.

## What misleads such a measurement?
- An advanced filter sent by hand needs its pick lists as `any`: an empty `payment_method` or `shipping_status` matches nothing and answers in 0.1 s. Read the form's fields first and check the count of the answer.
- Filters stay in the session: open `view_orders.php?reset=true` between two.
- Contacts that all share one phone number are all duplicates by phone.

Related: docs/memory/ui/site-grown-large-hunt.md, docs/memory/commerce/orders-list-bulk-actions.md
