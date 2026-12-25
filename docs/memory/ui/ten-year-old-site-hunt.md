---
name: ten-year-old-site-hunt
description: "Bug hunt of a site ten years old - what records made by much older versions hold after the upgrade, what the panel, the public pages, the jobs and the Site API do with them, and what read clean."
---

# A site ten years old

## Which values does an old record really hold after the upgrade?
- Dates that may be NULL: `products.timestamp`, `product_groups.timestamp`, `page.page_timestamp`, `contacts.timestamp`, `files.timestamp`, `folder.folder_timestamp`, `style.style_timestamp`, `user.user_timestamp`, `orders.order_date`. The other `*_timestamp` columns are 0.
- An order: `paid_at` 0, `charged_currency` '' and `charged_rate` 0 (the base currency), `refund_status` '', `cancelled_at` NULL; its lines `tax_rate`, `tax_country` and `stock_taken` NULL. A user: `user_created` 0. DATE columns `0000-00-00`.
- A form record and an order always got their date when they were written, so a date of 0 there is no old value.

## What was fixed? (PR #18735)
- The general job cancelled paid bank transfer orders from before 2026.4.4: `erp/erp-transfer-cancel-limit.md`.
- "Last Modified" of a record without a date read as 1 January 1970, or 30 November -0001 for `0000-00-00`. `get_relative_time()` and `get_absolute_time()` give a dash for a date `pg_time_not_known()` (`includes/fn/core.php`) tells; a new screen that formats a stored date itself asks it too.
- `sitemap.xml` gave a page, product or product group without a date the moment the file was drawn as its `<lastmod>`, so it looked changed at every drawing (issue #18744, PR #18787). `pg_sitemap_lastmod()` (`get_sitemap_info.php`) leaves the line out for such a date.

## What does an old transfer order read?
- Issue #18743, fixed by PR #18810: docs/memory/erp/erp-transfer-never-came.md.

## What read clean?
- 220 panel screens and 180 public pages with every later column at its default: no PHP warning, no broken amount. With 60,000 orders, 40,000 contacts and 40,000 form records no screen took 3 seconds.
- Every GET of the Site API: a missing date is null (`api_time()`).
- The other jobs: `membership_job.php` writes only about coming dates, `order_abandoned` has a window of a week, the shipping passes and label creation look at new orders, `privacy_retention` leaves a date of 0 alone, the sweep of uploaded files leaves an order's files.

Tests: `tests/time_not_known_test.php`, `tests/transfer_cancel_wait_test.php`, `tests/sitemap_lastmod_test.php`.
Related: docs/memory/ui/older-version-hunt.md, docs/memory/erp/erp-transfer-cancel-limit.md
