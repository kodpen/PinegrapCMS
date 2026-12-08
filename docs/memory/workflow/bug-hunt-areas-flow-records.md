---
name: bug-hunt-areas-flow-records
description: Bug hunt of 2026-12-08 on the flow boxes that read site records (list_records, record_get): what was read, the live-date fault fixed, what read clean
---

## What was read?
- `includes/workspace/flow_records.php` (list_records: page check, window, live field, split, items, Try), `includes/workspace/flow_record_get.php` (record_get: kinds, fields, rights, reads, data), their wiring in `steps.php` and `flow_anchors.php`, the boxes' parts of `workspace_flow.js` (`recordsFields()`, `recordGetFields()`, metas, `boxValues()`), and both test files.
- The field columns of record_get were laid against the tables (orders, products, contacts, bookings, ws_tasks, cart_quotes): every column is there, and times are unix ints where the box reads them as times.

## What was fixed?
- "Only records new since the last run" lost a post on a list whose live filter compares with "current date" (or uses "is less than"): the filter compares stored text, so a date and time value is shown only from the next midnight, but the box dated the record by the value itself.
- A run between the value and midnight did not list it, and the next run's window had already passed it: never read, nor counted as left out. The date is now the moment the list first shows it (`ws_flow_records_live_rules()`, `ws_flow_records_live_shown()`, the later of two rules); the query reads live values from the day before the edge. Test `test_workspace_flow_records_live_shown`.
- The news and magazine templates use "at most current date and time" and were not hit.

## What read clean or was left?
- record_get: rights per kind and per record, found 0 for out of reach, money, times, days and answers read clean.
- list_records: the page picker already leaves out binned pages (`pg_sw_widget_page_index()`). Over 50 records in one window, the rest are not read: the documented limit (`workspace-flows-records-window.md`), no fault.
- A window whose query matches over 500 rows (a bulk edit inside it) may cut an old-submitted scheduled post off the scan; left, as it needs a bulk change and a choice of order.
