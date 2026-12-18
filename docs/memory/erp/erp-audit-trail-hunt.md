---
name: erp-audit-trail-hunt
description: Bug hunt of the ERP audit trail (erp_audit.php, includes/erp/audit.php), 2026-12-18: the followed record's id across a Record filter change, the phone layout, and what read clean
---

## What was fixed?
- Following one record (`?type=invoice&id=5`, the invoice, quote and purchase order screens' Audit trail link), then picking another kind in Record and searching kept `id=5` in the hidden field: account #5's lines showed under "Only the entries for this record", and All records carried the id on to a later search.
- Now the form sends `id_type` beside the hidden id, and `erp_audit_filters()` drops the id when the Record filter names another kind. A link without `id_type` keeps its id. The filters are read by `erp_audit_filters($get)` in `includes/erp/audit.php` (arrays count as not given; a range given the wrong way round is turned).
- On a phone (below 576 px) the table scrolled sideways: the date and the user's address filled the 390 px screen and the Action column stood past its right edge. The table carries `erp-audit-table`; `backend.src.css` stacks an entry's date, user and action one under the other, the heading row kept for a screen reader.
- Pinned by `tests/erp_audit_trail_hunt_test.php`.

## What read clean?
- Every event `erp_event()` announces has its sentence in `erp_audit_event_text()` and its kind in `erp_audit_object_types()`; the Turkish of the sentences, filters and CSV headings reads right.
- Every ERP root screen that writes also calls `log_activity()` (the stock minimum quick edit logs from `includes/erp/stock_levels.php`).
- Deleted records: only a draft invoice (no event line, no link) and a quote template (no link by design) can be deleted, so no line links to a missing record.
- Escaping: record names, log lines, user names and IPs are passed through `h()`; event names through `pg_pill()`, which escapes.
- Who may open it: the screen's gate (role below 3, the ERP settings right or the accountant) matches the menu's (`USER_MANAGE_ERP_SETTINGS` holds for role below 3).
- The date filter's local midnights (`erp_audit_day_bounds()`), the paging by `before`, the user filter's `@job` and `@link`, and the CSV export's formula guard.

## What was left?
- Nothing that needs a decision.

Related: docs/memory/erp/erp-audit-trail.md
