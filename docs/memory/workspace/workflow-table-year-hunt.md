---
name: workflow-table-year-hunt
description: Bug hunt of a Data table in use for a year (#18896): choices merged, codes and currencies lost by a type change or import, rollup conditions, key imports of 5,000 rows, widget filters
---

## Which story was followed?
- A table of 4,900 rows with a row link, a lookup and two rollups in a second table; columns renamed, retyped and deleted, two choices made one, rows restored, its download imported again by the key, a second table filled for the next year. Store, screen (1,440 and 390 px, light and dark) and rollups on a sandbox; flows, site widget and API by their store functions or read.
- There is no "duplicate table": next year's table is a download imported as a new one (`workflow-table-round-trip.md`).

## What was fixed?
- A status choice taken off the list while rows held it (two choices made one): the rows showed no choice, the next save of a row dropped it, and the same label typed again got another key. Refused now: 409 `choices_held`, the choices with their rows ("Finished (1225)"). To merge: give the rows the other choice first (a filtered download, changed and imported by the key, for many).
- A new choice could take the key of a choice only deleted rows held; a restored row then came back with the new choice. `ws_wtable_column_held_values()` reads the bin too.
- Text into Number turned 05321234567 into 5321234567. `digits_lost` lists such cells (`ws_wtable_import_code_like()`), in a list of numbers too.
- Text into Money, and the file import, took "100 USD" as 100 of the column's currency: `currency_other` now. A column without a currency counts as the site's (`BASE_CURRENCY_CODE`). A type change given no currency takes the one every filled cell names. A file column of two currencies is offered as text.
- A rollup's condition on a column turned from Number into Money read 500 as 5.00: `ws_wtable_retype_rollups()` writes the conditions in the new type, in the same transaction.
- A rollup whose condition names a deleted column, or no longer fits, showed 0 or a smaller sum: it is empty, and the Columns drawer says so.
- An import by the key read and decoded every row for every row: 100 rows into a table of 4,900 took 1.9 s, and the whole file grew with it. A row that keeps its key reads no other row; new keys are held against cells read once a request (`ws_wtable_key_cells()`). Now 1,000 changed rows take 1.3 s, 4,900 new ones 17 s.
- A Data widget filtered by a deleted, closed or retyped column drew an empty table: staff see the muted line now, a visitor nothing.
- On the way: the Columns drawer covered the head that says why a column was not saved; the reason stands under the column.

## What read clean?
- Rename (formulas follow; flows, widgets, links and rollups name ids), restore after a type change, the download and its reading back, the pages: 0.4 to 0.9 s at 4,900 rows.
- A flow whose condition names a deleted column or does not fit is refused at publish and at each run.

## What was left?
- #18899: Number into Money changes what a flow's or a Data widget's condition, and the amounts a flow writes, mean. #18900: the Board's heads count 100 rows at most.
- A deleted row whose choice was taken off comes back without one.
- Money into Text writes the figure without the column's currency (`workflow-tables-column-type.md`).

## Tests
- `tests/workspace_wtable_year_test.php`, `test_data_view_a_filter_that_no_longer_fits_is_said`.
