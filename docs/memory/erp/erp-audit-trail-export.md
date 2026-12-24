---
name: erp-audit-trail-export
description: ERP Audit trail, Download as CSV and Export to Excel hold every line of the filter (the file stopped at 50,000 lines without saying so); slices, time limit, the sheet's row limit
---

## How many lines does the ERP Audit trail's file hold?
- Every line the filter matches, in both forms. `erp_audit_lines()` (`includes/erp/audit.php`) reads them newest first in slices of 1,000, each from the last id read, until a slice comes back short; `erp_audit_csv()` writes them.
- Before (#19248, PR #19253) the loop ended at 50,000 lines: the older ones were missing and neither the file nor the screen said so.

## What about a very long file?
- `erp_audit_csv()` lifts PHP's time limit (`set_time_limit(0)`), which also covers the workbook built after it. The rows wait in `php://temp`, not in memory (`platform/export-file-whole.md`).
- Export to Excel sends the whole CSV instead when the rows pass one sheet (1,048,575) or the workbook would not fit in `memory_limit` (`platform/list-excel-export-limits.md`); no line is dropped.

## Does the site's own Audit trail have a limit?
- Yes, 50,000 lines (`pg_audit_view_limits()`), and its screen says so (`core/audit-trail-screen.md`).

Test: `tests/erp_audit_export_whole_test.php`.

Related: docs/memory/erp/erp-audit-trail.md
