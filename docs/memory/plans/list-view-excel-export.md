---
name: list-view-excel-export
description: Plan (owner 2026-12-08): every panel list exports its view to Excel from the list driver: shown columns, current filter, search and sort, selected rows or the whole list; steps VX1 to VX6
priority: 6
---

## What is asked?
- Owner (2026-12-08, `workflow/decisions-made-product-186.md`): a list is given to a customer as an Excel table that holds what the screen shows: a hidden column is not in the file, the filter and the sort are followed.
- Today's "Export to Excel" (`platform/list-excel-export.md`) converts a list's CSV: fixed columns, every detail. It stays as it is.

## Which rule holds after it?
- Every list the driver draws (`includes/fn/list_table.php`, both modes) has one action, "Export this view to Excel". It is driver code: no screen gets code of its own for it.
- The file holds what `list-view-excel-export-file.md` says, nothing else. The server reads the rows again with the user's rights; it never writes cell text the browser posted.
- Never a short file without a word: a view above the row limit, a failed query or a failed write gives a refusal with its reason and no file.

## How is the screen put together?
- The list's bar (`.pg-list-table-tools`) reads: "Quick edit" (where the list has it), "Export this view to Excel", "Columns", "Details". The new one is an icon button like its neighbours (`pg-icon-button pg-icon-button-sm`, `bi-file-earmark-excel`), its name in `aria-label` and `title`.
- With rows selected its title reads "Export the selected rows to Excel" and the file holds those rows; with none it holds the whole view.
- While the file is made the button is disabled and the list's live region says "Preparing the Excel file…"; a refusal is shown as the list shows its other failures. An empty list has the button disabled.
- The button is not printed when PHP has no `ZipArchive`.
- No new modal, menu or setting. 390 px: the bar stays one line of icon buttons.

## What does not change?
- CSV exports, "Export to Excel" in the screens' own menus, the Products workbook (`commerce/products-file-round-trip.md`), every import.
- The column choice stays in the browser (`workflow/decisions-made-product-22.md`): the browser sends it with the request, the server keeps none.
- No schema change, no setting, no permission column.

## Which steps?
- VX1 to VX3 one after the other; each waits for the landing of the one before. Details: `list-view-excel-export-steps.md` (VX1, VX2), `list-view-excel-export-printed.md` (VX3), `list-view-excel-export-steps-2.md` (VX4 to VX6).
- VX1 (M) the pure core: columns, cell text, typed cells, the writer call. No screen.
- VX2 (M) server lists: the action, the button, the browser part. Opened on a sandbox.
- VX3 (M) lists printed whole: the ticket, the driver's hook. Opened on a sandbox.
- VX4 (M) typed cells of the commerce lists. VX5 (S) of the ERP lists. VX6 (S) of the remaining lists, and the close-out.
- VX4 and VX5 touch different files and may run side by side once VX3 has landed; VX6 is last.

## What is left for the import plan?
- The file carries no record id and no marker of its list: what an import needs to find a row again is decided in that plan. A view file made before then is not imported.

## Close-out
- VX6 moves the lasting rules to `ui/list-view-excel-export.md`, adds the line to `ui/list-table-overview.md`, deletes this plan's five files and names the changelog line in its PR body: `[NEW] Added "Export this view to Excel" on every panel list: the shown columns, the current filter, search and sort, the selected rows or the whole list.`

Related: docs/memory/plans/list-view-excel-export-file.md, docs/memory/plans/list-view-excel-export-printed.md, docs/memory/plans/list-view-excel-export-steps.md, docs/memory/plans/list-view-excel-export-steps-2.md, docs/memory/workflow/decisions-made-product-186.md
