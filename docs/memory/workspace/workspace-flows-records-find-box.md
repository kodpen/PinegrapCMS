---
name: workspace-flows-records-find-box
description: The Find records box of flows (records_find): kinds, conditions in SQL within the owner's reach, ready conditions, count ceiling, sums per currency, the list For each walks, measured times
---

## What is it?
- Step kind `records_find` ("Find records", PR #21212): a kind of record, conditions and a limit (1 to 50) give a list a For each box walks. Functions in `includes/workspace/flow_records_find.php`; kinds and fields are Read a record's (`workspace-flows-record-get-box.md`).
- Outputs: `count`, `more` (1 = more than `count`), `list`, `sum` (a text, one amount per currency), `sums` (a list of currency and amount; never added across currencies).

## Whose reach?
- The owner's, at publish and at each run (`ws_step_record_get_kind_allowed()`). `ws_step_records_find_source()` puts the reach in the query: a contact's groups, a form's folders, the booking agenda, a task's channels and people. A record out of reach is neither listed nor counted and takes no place of the limit.
- A run loads the owner with `ws_change_viewer_for_id()`; `ws_rights_for_id()` alone has no module rights and refuses every kind.
- Values are held from readers without edit. A role 3 member may build it.

## What do conditions compare?
- At most ten, all or any, over the kind's own fields: the list, operators and faults are those of Read rows (`ws_wtable_where_list()` with named columns), written as SQL by `ws_step_records_find_where_sql()`.
- Ready ones are fields too: `low_stock` (`pg_product_low_stock_site_where()`), `overdue` (the open amount as `includes/erp/notify.php` reads it) and `FIELD_age`, whole days since a date from the site's midnight (0 today, below 0 ahead).
- A condition the box cannot read meets nothing.

## Why is a fraction never compared by the database?
- MariaDB rounds it to the type of an indexed whole-number column: `contact_id = 2.5` found 3. `ws_step_records_find_number_sql()` answers "equals" a fraction with no record itself.

## How is a large store read?
- Count first: it stops at `WS_RECORDS_FIND_COUNT_MAX` (20,000) and says "more than"; it also gives the sums and the first ids. The list is a second query by those ids. No query a record; none for the list when nothing is found.
- Over the ceiling there are no sums: a part's sum would read as the whole.
- Measured on 1,000,000 orders (MariaDB 10.11 / MySQL 8.0): any of three conditions 367 / 135 ms with the ceiling, 3,398 / 1,307 ms without it; any of ten 764 / 374 ms.
- Slowest: a text found nowhere ("contains") 2,398 / 499 ms, the whole table read; 20,000 overdue of 200,000 invoices 1,111 / 1,075 ms, about half of it the reminder's own reading.

## On the canvas?
- `recordsFindFields()` and the shared `whereFields()` in workspace_flow.js: a condition's field has its own line, the comparison goes under it (`.wsf-where`). Beside each other the name was cut to one letter in the 340 px side panel, for Read rows too.
- Trying the box says its conditions in words (`whereSaid()`), for Read rows too; before, their JSON was shown.

Tests: `tests/workspace_flow_records_find_test.php`.
