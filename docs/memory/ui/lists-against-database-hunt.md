---
name: lists-against-database-hunt
description: Bug hunt of every panel list held against the database by a program (2026-12-29): filter, sort, count, page, totals, export; how it was walked, what was fixed, what read clean, what was left
module: list_table
---

## How was the walk done?
- Each list was filled with about 200 rows on a sandbox (every status, empty values, apostrophe, percent sign, underscore, Turkish letters, the first and last minute of a day and a month, equal sort values, two currencies, a deleted parent), then a program read each screen's own filters and sort headings and held the rows, the count, the totals and the export against SQL written from the label.

## How does a row of Pages, Subscriptions or Incoming e-invoices return to its filtered list?
- Pages (`includes/fn/page_list.php`): a visual page passes `send_to` to the visual editor. A classic page passes only `filter` to `edit_page.php`, whose arrow, breadcrumb, deletion and reloads use it: with `send_to` its Save would go to the list instead of the page.
- Subscriptions: `pg_subscription_send_to_query()` (`includes/fn/subscriptions_operator.php`) adds `send_to` to every form and reload of the subscription, Change product or quantity included.
- Before, each went back to the bare list. Test: `tests/list_filter_kept_after_row_test.php`.

## What did a dashboard figure and its list disagree on?
- "Orders today", the "N new orders" chip, the Orders card and Activity counted cancelled orders, the list they opened did not: `status=placed` (`dashboard-list-links.md`).

## What read clean?
- 26 lists served in batches: no row lost or shown twice between batches under equal sort values, count = rows, export = rows, about 120 filter and date checks at the edges of a day and a month in a site time zone that is not the server's.
- 43 printed lists: every sort both ways, the search with nine kinds of word, the Excel file.
- Advanced filters of orders, contacts and submitted forms (about 85 boxes); bookings by month, staff and status (140 pairs); the security log by category.
- Money: ERP registers, expenses, VAT, tills (running balances), account statements, aging, cheques, quotes, commissions.
- Five users with rights to a part only.

## What looks wrong but is meant?
- Bookings open without held and cancelled ones; an unknown category of the security log is no filter; Excel writes an amount as text while one row is in another currency; a contact with no date is outside every date range.

## What was not reconciled?
- The Visitors screens beyond their figures, `erp_stock.php` and bank statements (no rows). The order report's grand total with orders in two currencies was read in the code afterwards (`order-report-totals.md`).

Related: docs/memory/ui/list-search-paging-hunt.md, docs/memory/ui/dashboard-list-links.md
