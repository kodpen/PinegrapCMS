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
