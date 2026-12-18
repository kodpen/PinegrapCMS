---
name: lead-touch-hunt
description: Bug hunt of the first and last touch (lead_touch.php, its four save paths) and the Lead sources screen: what was fixed, what read clean, what was left
module: lead_touch
---

## What did the hunt read?
- `includes/fn/lead_touch.php`, its callers (`custom_form.php`, `submit_order.php`, `pg_booking_confirm()`, `erp_invoice_refresh_paid()`), `lead_sources.php` and `GET /reports/lead-sources`.

Related: docs/memory/visitors/lead-sources-report.md, docs/memory/visitors/lead-sources-customer-rule.md
