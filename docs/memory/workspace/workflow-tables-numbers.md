---
name: workflow-tables-numbers
description: How workflow tables read and show amounts and numbers (#3391, PR #3507, import PR #3524): ws_calc_number() for typed figures, site separators in file import and on display, machine form stored
---

## How is a typed amount or number read?
- `ws_wtable_screen_cell_from_form()` reads money and number fields with `ws_wtable_screen_figure()`, which is `ws_calc_number()` (the reader of the workspace's sums, `workspace-calc-numbers.md`) with a `%` refused. One rule for the whole module: a figure in a table reads as it does in a hesap block.
- Turkish site: `1.250` = 1250, `1.250,50` = 1250.50, `12,50` and `12.50` = 12.5. English: `1,250.50` = 1250.50, `1,250` = 1250, `1.25` = 1.25. A currency mark (₺, TL, $) around it is dropped.
- What it cannot read goes to the store as typed (`not_minor_units`, `not_number`). The store keeps the machine form: money in minor units, numbers as int/float. No data changed.
- A figure with more decimals than the column keeps (Number or Money) is refused as `decimals_over`, "This column keeps fewer decimals: round the number or raise Decimals.", in the grid, the row drawer and a task field; before #23240 it was rounded without a word, 0,05 to 0. A filter's amount, the API, flows and file imports still round.

## How are they shown?
- `ws_wtable_screen_figure_text()` writes a machine figure with the separators of `ws_calc_decimal_comma()`: the list, the board and formula results grouped (`1.250,50 TRY`, `1,234.5`); the edit field ungrouped (`1250,50`), since a lone group of three digits would read back as thousands (a 3-decimal amount `1,234` reads back as 1.234 in Turkish).
- The currency stays the column's code after the figure. The `not_minor_units` hint names the sample the site's way ("Write an amount, such as {var:1}.", 12,50 / 12.50).
- Tests switch the language with `ws_calc_decimal_comma(true|false)` (`tests/workspace_wtable_screen_test.php`).

## What was the symptom?
- Turkish panel: `1.250` saved as 1,25 TRY without a warning, `1.250,50` refused ("12.50 gibi bir tutar yazın."), amounts shown `1.25 TRY`, numbers `1234.5`. The form reader turned `,` into `.` and matched a dot-decimal pattern; the list wrote `number_format($value, 10, '.', '')`.

## How does the file import read numbers?
- `ws_wtable_import_number()` (`workflow-table-import.md`, PR #3524) reads a lone mark before three digits by the site's language, as `ws_calc_number()` does: Turkish `1.250` = 1250, `1,250` = 1.25; English `1,250` = 1250, `1.250` = 1.25. A lone mark not before three digits stays the decimal (`1,25`, `1.25`); both marks read as before. A head of four digits or a lone `0` is no thousands group (`1234.567`, `0.250` keep decimals).
- A number cell of a workbook is no typed figure: 1.234 there stays 1.234 on every site (`workflow-table-round-trip.md`).
- A repeated mark is thousands only in groups of three after a head of one to three digits (`1.234.567`); anything else (`192.168.1.10`, `1.2.3`) is no number, so a column of IP addresses or versions is guessed text and a text cell does not retype into a number (before, they read as 192168110 and 123).
- Before, a lone mark was always the decimal: a Turkish file's `1.250` came in as 1.25.

## What happens to the amounts when a money column's decimals change?
- They keep their value: the column form's Decimals (or `options.decimals` over the API) runs the type change first (`ws_wtable_options_convert_cells()` in `ws_wtable_column_update()`, `ws_wtable_column_retype()`; a date losing its time and a Number losing decimals go the same way, `workflow-tables-column-options-convert.md`), rescaling each cell in whole numbers: 12,50 at 2 decimals is 1250 → 12500 at 3; at 0 it is refused `decimals_lost` and the cells are listed under the column.
- Options sent without decimals or currency keep the column's own (they reset to 2 and none before).
- Symptom before PR #10370: the options alone changed, so 1.250,50 TRY read 125.050 TRY after decimals 2 became 0.
