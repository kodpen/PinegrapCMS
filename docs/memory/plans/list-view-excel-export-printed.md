---
name: list-view-excel-export-printed
description: Plan list-view-excel-export, step VX3: the export of a list printed whole, by a session ticket and a second GET of its screen; the hook in the driver, the test over the screens, the lists to try
priority: 6
---

## VX3: what does the export of a list printed whole do?
- These lists have no source function: their screen builds the rows and calls `pg_list_table_printed()` (93 files). The screen is run again, by a GET, so none of its POST handling runs.
- Action `list_table_export_ticket` (POST, token): keeps `list`, `columns` and `ids` in the session under a random ticket, one per user, valid two minutes, used once; answers the ticket.
- The browser then opens the address it is on with `pg_list_view_export=<ticket>` added. `pg_list_table_printed()`, when the ticket is this session's and names its list, keeps the rows of the ticket's ids in their order, writes the file and ends the request. A ticket that is unknown, old or of another list is ignored: the screen prints as usual.
- No output may be sent before the file: `tests/list_view_export_screens_test.php` reads every file that calls `pg_list_table_printed()` and fails on an `echo`, `print` or closing PHP tag before the call. A screen it finds is fixed in this step.
- A page with several lists: the ticket names one list; the others print nothing, since the request ends.
- Sandbox, as VX2: All Orders, All Gift Cards, All Page Styles, All Countries, Short Links, ERP Accounts, ERP Invoices, and the ERP account matching screen (five lists on one page: export two of them). A search typed in the browser and a sort by a clicked heading must both be in the file.

Related: docs/memory/plans/list-view-excel-export.md, docs/memory/plans/list-view-excel-export-steps.md, docs/memory/plans/list-view-excel-export-file.md
