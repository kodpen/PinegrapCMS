---
name: bug-hunt-areas-excel-export
description: Bug hunt of the Excel export (2026-12-04, PR #13277): xlsx writer, lists' Export to Excel, Paraşüt sheets, ERP export, report workbooks; three faults fixed, what read clean
---

## Which area was hunted?
- A coordinator's area 52: `includes/fn/xlsx_write.php`, `list_excel.php`, `parasut_sheet.php`, `includes/erp/export.php`, `edit_orders.php` (Export for Paraşüt), and the callers `lead_sources.php`, the volunteer, walk-in queue, application and survey reports, `view_carrier_scorecard.php`, `privacy_centre.php`, the lists with `pg_list_excel_capture()`.
- Left out: the xlsx reader (XL1–XL3, hunted), Workspace, forms.

## What did the hunt's PR fix?
- Audit Trail and ERP Audit Trail: a quote inside the Before, After or Details JSON broke the row in Excel and in Export to Excel (backslash escape in `fputcsv()`); both write with `pg_csv_escape_char()` (`platform/list-excel-export-limits.md`).
- A sheet name starting or ending with an apostrophe, `History`, or with a control character gave a workbook Excel calls damaged (`platform/xlsx-sheet-names.md`).
- Export for Paraşüt: ADRES joined the two address lines with nothing between them (`erp/erp-parasut-legacy-export-text-cells.md`).

## What was read clean?
- Text is always an inline string, never a formula, in all three writers; `<`, `&`, quotes and control characters escaped; Turkish letters pass as UTF-8.
- The lists' type maps against their CSV headings (orders, gift cards, customers, visitor report, audit trails, aging, cash flow); negative amounts are not formula-guarded, so they stay numbers.
- Permissions: Export to Excel is the CSV branch's own; the ERP export refuses a receipts profile without the cash right, on the form and on the post; a staged file downloads only in the session that made it; the report workbooks sit behind their screens' gates.
- The size fallback to CSV, the file names, the Paraşüt sheets' 20 and 17 columns in both exports, the ERP amounts and rates as numbers.

## What was not run?
- No Excel here: the names Excel refuses are those the product's own editor refuses (`office-sheets.md`); nothing was opened in Excel or uploaded to Paraşüt.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/list-excel-export.md
