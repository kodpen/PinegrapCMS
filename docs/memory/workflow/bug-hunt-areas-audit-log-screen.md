---
name: bug-hunt-areas-audit-log-screen
description: Bug hunt of the Audit trail screen (view_audit_log.php, includes/fn/audit_view.php): filters, WHERE clause, CSV export, stored values shown
module: audit_view
---

## What did the hunt read?
- `includes/fn/audit_view.php` and `view_audit_log.php`: the filters, the WHERE clause they become, the CSV export and how a stored side of a change is shown (2026-12-05).

Related: docs/memory/core/audit-trail-screen.md, docs/memory/workflow/bug-hunt.md
