---
name: list-view-export-action
description: Export this view to Excel on a server list (list_table_export): the button, the hidden form into a frame, the selection, the 1,000-row walk, the 100,000-row limit, refusals, log line
module: list_view_export
---

## Where is the button?
- `pg_list_table_html()` prints it in `.pg-list-table-tools` after "Quick edit" and before "Columns": `pg-icon-button pg-icon-button-sm pg-list-table-export`, `bi-file-earmark-excel`, its name in `aria-label` and `title`.
- Only where `pg_list_table_exports($source)` holds: a server list (not `all`) in `pg_list_table_definitions()`, or a named list printed whole (`list-view-export-printed.md`), and PHP with `ZipArchive`.
- `assets/js/pg_list_table.js` (`paintExport()`): the name reads "Export the selected rows to Excel" while rows are selected, else "Export this view to Excel"; disabled on an empty list and while a file is made.
- The hover name goes through `nameTip()`: the panel's title popover moved `title` to `data-bs-original-title` when bound, so the name is written there (and into an open popover); setting `title` alone left the hover saying "Export this view to Excel" with rows selected (fixed in VX3).

## What does the browser send?
- `exportView()` posts a hidden multipart form (api.php reads multipart fields as the request) into a hidden iframe, so the list stays: `action=list_table_export`, `token`, `list`, `params` (JSON, the filters included), `search`, `sort`, `columns` (JSON, the shown keys in their shown order, `exportColumns()`), `selection` (the payload as JSON, or empty) and `title` (the table's `aria-label`, the sheet's name).
- It drops the `pg_download` cookie, says "Preparing the Excel file…" in the foot's status and live region, then polls the cookie every 400 ms (`pg_download_marker_hook()` sets it on the attachment); the wait ends with "The Excel file is ready.".
- A refusal is JSON loaded in the frame: its `message` goes to the foot's status line, as a failed batch does. An empty answer (a PHP fatal) or an HTML page fails too (`exportFrameAnswer()`, #15319). The frame and form are removed a second after the end.

## What does the action do?
- `pg_panel_list_table_export()` (`includes/panel/lists.php`, any_role + token, `write => false`): `validate_user()`, `validate_token()`, the list's definition, its source function as the gate (403 on null), `pg_list_table_apply_sort()` without keeping the sort.
- `pg_list_view_export_request()` reads the form. A whole-list selection (`condition`) brings the parameters and search it was made with; picked ids are those rows whatever the search.
- `pg_list_view_export_scope()` joins `pg_list_table_selection_where()` to the list's own WHERE (rights first), so the first batch's `total` is the file's count.
- The walk reads batches of 1,000 (`pg_list_view_export_batch()`, passed as `pg_list_table_page()`'s fourth argument; the rows action keeps 100) until `next` is null (`pg_list_view_export_rows()`).

## When is there no file?
- `total` above 100,000 (`pg_list_view_export_max_rows()`): 413 with "This view has {n} rows; at most {max} can be exported at once. Narrow the list with a filter or the search.", before anything is written.
- A failed batch, a cursor that restarts, the view growing past the limit, a failed write, or rows written not equal to rows read: the temporary file is deleted and 500 "The Excel file could not be written.".

## What is sent and logged?
- The workbook is written to `data/temp/view_*` (`pg_list_view_export_temp_path()`) and sent as `<list>-<YYYY-MM-DD>.xlsx` (`pg_list_view_export_file_name()`) by `pg_list_view_export_send()`, then deleted.
- One Site Log line through `log_activity()` (in `pg_list_view_export_send()`): "exported the {list} list to Excel ({n} rows)". A source's `exported` callable (rows, search) runs first (the audit trail's `export` line).
- Tests: `tests/list_view_export_action_test.php`.

Related: docs/memory/ui/list-view-export-core.md, docs/memory/ui/list-table-driver.md, docs/memory/ui/loading-curtain.md
