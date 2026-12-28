---
name: workflow-tables-pickers
description: A Data table's person and record link cells chosen from a search dropdown in the grid and the row drawer (#15613): the kinds, the ?wt_pick= answer, typed kind:id, keys, styles
---

## What opens the picker?
- In the grid (a writer's table view), a person or record link cell opens like any changed cell (double click, Enter, F2): `ws_wtable_grid_cell_editor()` gives `person` / `link`. A dropdown floats under the cell (`.menu.ws-wt-pick-float`, fixed, follows the cell on scroll).
- In the row drawer, a record link field (`input[data-ws-wt-pick]`) becomes a hidden value with the chip, the kind control and a search under it; the list opens under the search while it has the focus. The drawer's person field stays the searched select (`data-pg-combobox`).

## What does the dropdown hold?
- The chosen one as a chip (`.pg-pill`) with a remove button: removing saves the cell empty.
- A record link: the kind as a segmented control (`.pg-seg`) when the column takes several; rows with name, detail, the kind's tag and `#id`. A person: the team, searched in the page (`matchPeople()`: every word in the name, Turkish letters folded, the chosen person first, eight at most).
- `kind:id` (or `kind #id`) typed in the search is taken as it is (`typedLink()`), when the column takes that kind.
- Keys: arrows move, Enter chooses, Escape closes; taken on the window in capture, ahead of Bootstrap's `.menu` handler (`ui/own-menu-dropdown-keydown.md`). A closed drawer field leaves Enter and Escape to its form and drawer.

## Where does the search come from?
- `GET workspace_wtables.php?id=N&wt_pick=<column>&kind=&q=`: a writer only, a kind of `ws_wtable_pick_kinds()` (the column's kinds in its order that the reader may tag and whose feature is on, `ws_wtable_kind_types()`; every such kind when the column names none). It answers `ws_ref_search()` rows through `ws_wtable_pick_rows()` (value `kind:id`, label, detail); an empty query gives the kind's latest eight.
- The person list is the team in the script's settings (`ws_wtable_grid_script_config()` `people`, printed only when a person column exists).

## How is it saved?
- The grid posts `row_cell` as for every cell (`workflow-tables-grid.md`); the drawer posts its form as before. The store checks the kind (`link_kind_refused`) and the person.

## Where is it?
- `assets/js/workspace_wtable_grid.js` (`picker()`), printed for every writer of a table with columns, rows or not; rules in `ws_wtable_pick_style()` (`includes/workspace/wtable_screen_grid.php`).
- Tests: `tests/workspace_wtable_grid_test.php`, `tests/workspace_wtable_grid_js_test.php`.
- The grid, the Board and the Gallery show the record's name, as the drawer's chip (`ws_wtable_record_names()` over `ws_refs_resolve()`); a record the reader may not see, or one gone, reads `kind #id`. A download, the API, the channel card and a canvas keep `kind #id`: the import reads it back, and an application is told no name there.
