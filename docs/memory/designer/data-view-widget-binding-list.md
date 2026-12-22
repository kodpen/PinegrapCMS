---
name: data-view-widget-binding-list
description: The Data widget's designed rows bound to columns: Bind Data's column groups, the panel's Columns binding list with "Add to the row", Sort by and Direction, the amber band for a closed column
module: widgets_data_view
---

## What does Bind Data offer a part of designed rows?
- A `data_view` branch in `_propsDataBindingRows()`, its groups from `_sdDataViewBindGroups(table, inLoop)`: inside the main loop "Columns of the Data table" (`__data_col_<id>` per open column) first, then anywhere "Column headings" (`__data_head_<id>`) and "This view" (`__data_title` "Title", `__data_more_rows` "More rows"); the row position tokens inside the loop.
- `_getSystemWidgetRegionType()` answers `data_view` (before #17297 it fell to `form_list_view`: Bind Data asked for a form and the canvas drew "‹value›"); the canvas now names a bound part by its column, as "‹Region›".
- `_swBindTokenOptions()` (Value in the text) gives the same tokens; `_swBindLabel('data_view', token)` names them by `_sdDataViewTokenLabel()`: the column's name, a heading as "Name (heading)".
- A part bound to a column the table no longer opens keeps its binding: the list shows it selected as "Column #n (closed to the site)" with the amber line "A part reads a column closed to the site". Its name is never known: the server never sends a closed column.

## What does the panel's "Columns" hold for designed rows?
- Under "Show as" and "Also add as JSON": one line per open column with its name, a type badge (`_sdDataViewTypeWord()`: Text, Number, Money, Date, Tick, Status; formula is Number, other types Text), a check "Bound" while a part reads its `__data_col_` token (`_sdDataViewReadIds()`), and an icon button "Add to the row" (`bi-plus-lg`).
- "Add to the row" (`data-sw-dv-bind-add`, the part `dataviewrows`' `addColumn`, `_sdDataViewAddPart()`): a table loop row gets a `td` bound to the column (number, money, formula `text-end`) and the head row its `th`; any other row a part beside its last column part, as that one is written, else a `p` in the row's innermost block, else in the loop (`data-view-rows-hunt.md`). One undo step (`_sdDataViewTreeStep(sid, tree, null, null)`).
- An amber hint "A part reads a column closed to the site" under the list while a part reads one.
- Then "Sort by" ("As the table stands" and the open columns, stored as `sort` = the column id) and, when a column is chosen, "Direction" ("A to Z" / "Z to A", `dir`). Then "Rows", "Filter", "Title" as for a table.

## What happens on the canvas when a column closes?
- The part reading it fades with the chip "Off — this column is closed to the site" (`_sdDataViewBindingOff()` in the wrapper pass, as other switched-off parts). A table cell is its own wrapper and skips that pass: `_sdDataViewMarkBand()` fades it.
- A changed table list (`_sdDataViewTablesGet()`, 30 s rule) redraws the canvas as well as the panel, so a column closed in another tab shows without another edit.
- The loop band turns amber (`sd-dv-closed`, `#b45309`) with the words "A part reads a column closed to the site" in place of its own (`_sdDataViewMarkBand()` in `_sdAppendDataView()`), the table band variant too.
- Nothing is judged while the table's columns are not at hand or the table itself is closed: the widget's staff line says that.

## Does fitting the description change the layout?
- No. `_sdDataViewFit()` takes only the settings: a sort by a closed column goes back to `none`, closed column ids leave `columns`; no binding is rewritten and no part deleted, so a column opened again under Site access reads at once.

## Where is it tested?
- `tests/data_view_rows_test.php`: the tokens' columns and reads, the closed read, the groups and type words, "Add to the row" for a table row, a card and an empty loop, the fit leaving the layout, the wiring.

Related: docs/memory/designer/data-view-widget-panel.md, docs/memory/designer/data-view-widget-rows-editor.md, docs/memory/designer/data-view-widget-rows.md, docs/memory/designer/catalog-binding-disabled-no-output.md
