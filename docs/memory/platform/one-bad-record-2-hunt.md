---
name: one-bad-record-2-hunt
description: Second half of the hunt for lists one broken row stops (2026-12-29): shipping labels, ERP and customer figures, marketplace pulls, seo jobs, page bundles, Workspace imports, bulk actions
---

## Which jobs and lists did one bad record stop?
- Marketplace orders (job, Pull Orders, webhook): an import stopped by a database error ended the run, and the next run passed over that order for good without a word: `commerce/marketplace-import-stopped.md`.
- The accessibility pass: a page whose own code ends the process came first at every run, no page behind it was checked: `scheduled-job-resume.md`.

## What was read and is clean?
- Shipping labels (`shipment_label_auto.php`): each parcel caught, tries counted. Tracking follows its own next-check time.
- `erp_stock_alert_job.php`, `erp_stock_plan_job.php`: one query or a cursor; a mail that fails is told.
- `lead_score.php`, `customer_values.php`, `customer_rhythm_pass.php`, `delivery_tower_passes.php`: cursor and state file, a failed query keeps the place, odd dates and missing contacts give no error.
- `google_analytics_job.php`, `seo_search_job.php`, `seo_score_job.php`, `seo_analyze_job.php`: the last two mark an item before they work on it.
- `page_bundles.php` publishing: one bundle at a time, a dead one is closed. Picture sizes: a picture that kills the run is left out (`.try`, then `.skip`).
- Marketplace pushes: the queue leases, counts attempts and gives up; a refused row leaves the batch.
- `erp_export.php` and `includes/erp/export.php`, `erp_orders_to_invoice.php`, ERP invoices' bulk actions, `order_payments_bulk.php`: each row has its own answer.
- Bulk actions of orders, contacts, products and files (the explorer too), `optimize_image.php`: a refused row is counted and named.
- Workspace: board, notes and table imports, the bulk changes: refused rows reported by line, the rest written.
- Volunteer and application reminders: each one is claimed before its mail goes.

## What is weak but was left?
- `mp_sync_buybox_account()`: a call their service refuses is not dated, so the same ten listings are asked first again. No answer of theirs that refuses ten for one barcode is known, and three failed passes send the `buybox_failing` alert.
- `pg_page_bundle_job_finish_dead()` and `erp_order_profit_job.php`: only a lost connection stops them.

## What was not read?
- `customer_rhythm_tell.php` past its rules, `delivery_problems.php`, `page_bundles_again.php`, `pg_seo_recalculate()`.
- Workspace `notes_enex.php`, `notes_notion.php`, `notes_keep.php`, `notes_onenote.php`, `channel_export.php`, `scheduled.php`, `bulk_work.php`.
- `mass_edit.php`, `duplicate_products.php`, `handle_products_bulk.php`, `handle_recycle.php`, `page_bulk.php`, `marketplace_repricer.php`, the Merchant Center connector.

The first half is PR #23442.

Related: docs/memory/platform/job-scripts-hunt.md, docs/memory/platform/general-job-failed-query.md
