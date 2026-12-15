---
name: erp-overdue-menu-count
description: The ERP row's overdue count in the main menu reads only settlements dated up to today, so an invoice paid by a later-dated cheque is still counted
---

## Why does the ERP count include an invoice that reads paid?
- `pg_erp_overdue_badge_sql()` (`includes/fn/ecommerce.php`) keeps an issued sales invoice whose status is open, or whose status reads paid only because of a settlement dated after today (a cheque receipt keeps the date written on it).
- What is still owed is the total less settlements dated up to today and live returns; the stored `paid_total` and `status` count every settlement whatever its date, so the count never reads them for the amount.
- Before, such an invoice was missing from the count while still owed today. It follows the Overdue list's own rule (`erp_aging_invoices()`, `erp-aging-and-due-date.md`). Test: `tests/erp_overdue_badge_test.php`.

Related: docs/memory/ui/main-menu-counts.md, docs/memory/erp/erp-aging-and-due-date.md
