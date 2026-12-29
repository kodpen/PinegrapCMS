---
name: workspace-flows-row-cell-written
description: cell_<id>_text beside cell_<id> in flows: a Data table's choice, money and date as the table writes them, for texts; which rows lists carry it, the room it takes, what a type change says
---

## Why does a flow text read "s1" and "9990" instead of "South" and "99.90"?
- `cell_<id>` is the value as the table keeps it: a choice's key, money in minor units, a date as `YYYY-MM-DD`. Conditions, cells of another row and MCP arguments need it so, and it stays so.
- For a text there is a second value, `cell_<id>_text`, labelled "<column>, as the table writes it" (#23243). It has the screen's words: the choice's name, money with the column's decimals and currency, the date in the site's format (`ws_wtable_screen_cell_text()`).

- A figure is written out in full with the point, in a cell and as an item of a For each box: PHP's `4.0E-5` and `1.0E+15` became `0.00004` and `1000000000000000` (`ws_flow_figure_text()`, #23267). Conditions answer the same for both forms. Inside a list cell's own JSON a number keeps JSON's form.

## Which columns have it, and where?
- Choice, money and date columns only (`ws_flow_row_written_type()`). A lookup or a rollup has it too, written by the column it shows; the picker offers it only when that column is one of the three, or is in a table the person does not read (the flow runs as its owner).
- The row start box, "Read a row", and the fields of each row of "Read rows of a table" (For each). The totals of a money column there too: `sum_<id>_text`, `avg_`, `min_`, `max_`, labelled "Sum of Price, as the table writes it" (#23325; before it a mail said 12345 for 123.45). Totals of a number or formula column are written as kept.

## What is it when there is nothing to write?
- An empty cell, a choice deleted since, a row that is not there: empty, never the key, so "When empty, write" works.
- A column deleted since: no value, as `cell_<id>`.
- The columns are those of the moment it is read: a choice renamed while a run waits is written by its new name in a row start box's value.

## Does it change a flow made before?
- No. `cell_<id>` and the row list are the same to the byte when no box reads a `_text` value.
- The list of "Read rows of a table" is cut at 32 KB: a row carries `cell_<id>_text` only for the ids some box or For each field names (`ws_flow_row_written_reads($graph)`), so no running flow holds fewer rows than before.
- "Read a row" keeps all of them while the box's result fits (`ws_step_row_get_fit()`), else only those read: the longest value is dropped from a result past its limit, and that must not be a kept cell. "Read rows of a table" does the same with its written totals (`ws_step_rows_get_fit()`), so its list stays.
- A run made before the box read the value has no `_text` in its kept rows: a try against that run shows it empty, a new run fills it.

## What does a change of the column's type say?
- `cell_<id>_text` is named among the values known only as the flow runs when the new type has no written value. Between the three types, or money at other decimals, it is written right and not named. A total's text is named as soon as the new type is not money.

Related: [[workspace-flows-code-names]], [[workspace-flows-row-get-box]], [[workspace-flows-rows-get-box]], [[workflow-tables-type-change-flows]]
