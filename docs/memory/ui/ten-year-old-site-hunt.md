---
name: ten-year-old-site-hunt
description: "Bug hunt of a site ten years old - what records made by much older versions hold after the upgrade, what the panel, the public pages, the jobs and the Site API do with them, and what read clean."
---

# A site ten years old

## Which values does an old record really hold after the upgrade?
- Dates that may be NULL: `products.timestamp`, `product_groups.timestamp`, `page.page_timestamp`, `contacts.timestamp`, `files.timestamp`, `folder.folder_timestamp`, `style.style_timestamp`, `user.user_timestamp`, `orders.order_date`. The other `*_timestamp` columns are 0.
- An order: `paid_at` 0, `charged_currency` '' and `charged_rate` 0 (the base currency), `refund_status` '', `cancelled_at` NULL; its lines `tax_rate`, `tax_country` and `stock_taken` NULL. A user: `user_created` 0. DATE columns `0000-00-00`.
- A form record and an order always got their date when they were written, so a date of 0 there is no old value.

## What read clean?
- 220 panel screens and 180 public pages with every later column at its default: no PHP warning, no broken amount. With 60,000 orders, 40,000 contacts and 40,000 form records no screen took 3 seconds.
- Every GET of the Site API: a missing date is null (`api_time()`).
- The other jobs: `membership_job.php` writes only about coming dates, `order_abandoned` has a window of a week, the shipping passes and label creation look at new orders, `privacy_retention` leaves a date of 0 alone, the sweep of uploaded files leaves an order's files.
