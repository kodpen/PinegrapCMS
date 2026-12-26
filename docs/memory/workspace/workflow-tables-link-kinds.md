---
name: workflow-tables-link-kinds
description: The record kinds of a Data table's "Record link" column (#21533): tick boxes by label, which kinds are offered, one refusal at every door naming the kinds, a column stored with an unknown name
---

## How are a column's record kinds chosen?
- Data › a table › Columns, type "Record link": a tick box for each kind, named as `ws_ref_types()` labels it; none ticked takes any kind. It was a text field for internal names (#21542). The keys are stored as before (`options.kinds`); the form posts `options[kind_<key>]`, and the kinds the column had keep their order (a cell's picker opens on the first).

## Which kinds are offered?
- `ws_wtable_site_kinds()`: every kind of `ws_record_kinds()` whose feature is on (`ws_record_module_on()`); the form and the pickers take those the person may tag. A task, a plan item and a channel are no record: no picker lists them.
- A kind the column has and the person may not see stays in the form, ticked, by its label, so their save does not take it away.

## Where is a wrong name refused?
- In `ws_wtable_kinds_refusal()`, asked by `ws_wtable_column_input_check()`: the form, the Site API with its dry run, the MCP tools, the starters and the import make and change a column through it. No flow step makes a column. Code `kinds_invalid`; the refusal carries `unknown` and `kinds`, worded by `ws_wtable_kinds_refusal_text()`: labels on the screen, keys in the API.
- A kind whose feature is off is refused for a new column too.

## What of a column stored with an unknown name?
- It stays: a rename, or options sent with the same name, are taken (names the column has already pass). Its form names what is wrong and shows the name ticked; the row form and the grid's picker say why nothing is found (`ws_wtable_kinds_hint()`, the picker's `note`). Unticking it and choosing a kind mends it.
- A feature switched off later reads the same way until it is on again.

## What is not checked?
- A cell of a column that takes any kind is checked for shape alone (`ws_wtable_cell_check()`): `musteri:12` typed by hand is stored there and reads `musteri #12`.

## Where is it?
- `includes/workspace/wtable_kinds.php`, required by what draws or changes such a column, never by `bootstrap.php`. Tests: `tests/workspace_wtable_kinds_test.php`.

Related: docs/memory/workspace/workflow-tables-pickers.md, docs/memory/workspace/workflow-tables-screen.md
