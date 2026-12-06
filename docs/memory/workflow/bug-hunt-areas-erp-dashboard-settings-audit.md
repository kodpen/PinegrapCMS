---
name: bug-hunt-areas-erp-dashboard-settings-audit
description: Bug hunt of the ERP dashboard, ERP settings, the audit trail, the export and the numbering (2026-12-04): what was fixed, what read clean, what was left
---

## Which area and files?
- `erp_dashboard.php`, `erp_settings.php`, `includes/erp/settings_cards.php`, `includes/settings/accounting.save.php` (the series), `erp_audit.php`, `includes/erp/audit.php`, `erp_export.php`, `includes/erp/export.php`, `includes/erp/archive.php`, `includes/erp/numbering.php`.
- Hunted in PR #13190; tests `tests/erp_dashboard_settings_audit_hunt_test.php`.

## What was fixed?
- Numbering: the first document of a series and year saved twice at once refused the second save with a duplicate key; the series row now opens with `ON DUPLICATE KEY UPDATE` (erp-document-numbering).
- Settings: a 9- or 10-character invoice series made every derived series (A, I, AI, S, T, P) too long for its VARCHAR(10) column; the series now takes at most 8.
- Export: the receipts file was open to a user without the cash right; it now needs it. A run that reached 20,000 records was cut without a word; it now warns (erp-export-direction-and-dates).
- Audit trail: received e-invoice and quote template lines had no Record label (the CSV showed `edoc`, `quote_template`); the date filter was an hour off across a daylight saving change (erp-audit-trail).

## What read clean?
- Dashboard: every card's link against its report, an empty site (no tills, no documents: shares all 0, margin a dash), the cash right hiding the till card and today's movements.
- Settings: each card saved twice, the role < 3 notice for a form left open, the template Save/Reset and its log lines.
- Audit: every announced event has a sentence, array filters, link lines, CSV BOM and formula guard.
- Export: BOM and separator, Turkish text, the direction rules, the staged download token. Archive: the deferred render and the newest-copy join.

## What was left?
- Nothing opened as an issue.
