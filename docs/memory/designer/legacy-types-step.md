---
name: legacy-types-step
description: The move run's types step (LE5b): it converts no page type in 2026.11.0, the list of kinds measured to look the same is empty; the dry run row that says so; how the step works for a listed kind
module: legacy_to_designer_run, legacy_to_designer_plan
---

## Which page types does it convert?
- None in 2026.11.0 ([[legacy-types-measured]]). Below: a listed kind.

## What does the types step do?
- Last step of every style, alone and in a set (`pg_ltd_steps()`): `pg_ltd_run_types()` reads each moved page whose tree still holds its own System region (`pg_ltd_tree_has_own_system()`), a set's pages by their `origins`.
- Only a `convert` target (`pg_ltd_type_target()`: a listed kind, stock layout or a file dropping nothing, every setting held: [[converted-page-type-settings]]) is converted; `look`, `held` and `file` pages stay classic (`legacy-stock-types.md`). A file target's tree comes from `pg_ltd_type_file_widget()` ([[layout-type-converter]])
- The run and both dry runs read their targets in one function, `pg_ltd_type_targets()` (what a layout file drops first), so they cannot decide differently.
- The widget (`pg_ltd_type_widget()`, pure): settings `regionType` plus `pg_layout_widget_seed()`; layout the kind's kept starter through `pg_layout_widget_tree_apply()`. It takes the region's place (`pg_ltd_type_splice()`, the region's `_id` kept), the share buttons (`legacy-converted-share-buttons.md`) and RSS icon around it, and the page is saved through `pg_ltd_save_page()`.
- One widget a page, named `<page-slug>-<kind-slug>-widget` (`pg_ltd_widget_name($page_name, $kind)`); a resumed step finds it again by name, settings and layout (`pg_ltd_widget_row_where()`, the layout as `MD5(tree_json)`), so two pages whose names give one slug never share a widget. A region widget is found by name and settings only.

## Where do the starter layouts come from?
- Architect's answer: `legacy-run-starters.md`. The Convert form (`#ltd_convert`, `data-kinds` = `pg_ltd_plan_type_kinds()`) loads `style_designer.min.js` only when pressed, asks the editor's texts (`ajax=1`, `step=i18n`, token checked, `pg_designer_i18n_map()`), calls `StyleDesigner.starterTree(kind)` and posts the trees as `starters` (`pg_ltd_convert_script()`).
- The dry run prints `pg_ltd_convert_script()` whenever Convert shows, page types or none. With no kinds it sends at once, and its `send` disables the button. Before #17061 it printed only with kinds: the form posted natively, and a double press came back with "A move is already under way." although the run had started.
- The screen keeps only the kinds its dry run converts and trees rooted at `root` placing no shared component, 8 MB at most (`pg_ltd_starters_clean()`); `pg_ltd_run_start()` passes each through `_validate_and_clean_tree_json()`.
- Kept in `data/temp/legacy_to_designer_starters.json` (`pg_ltd_starters_path()`) beside the cursor; removed when the run ends or the next starts.

## What if a kind has no starter?
- The page keeps its System region and the report says so ("… keeps its System region: its widget's layout did not come with Convert."). Never an empty widget.
- A posted starter the editor's tree check refuses has a report line with the check's reason (`pg_ltd_starters_refused_lines()`). The check refuses every starter with a list: it takes a widget's own `loop_area` for one outside a widget. Mend it before a kind with a list goes on the measured list.
- If the editor script cannot load, the screen says so; the next Convert press moves without starters.

## What does the dry run show?
- The pages by name in "Page types": `convert` under Becomes editable, `look` under Stays code. The run's report counts the `look` pages in one line; both counts come from `pg_ltd_type_names()`.

## Tests?
- `tests/legacy_editable_types_test.php`: kinds, posted trees dropped, settings put in, a missing kind, the splice, the row, the wiring. `tests/legacy_to_designer_run_test.php`: the steps with `types`.

Related: docs/memory/designer/legacy-stock-types.md, docs/memory/designer/legacy-to-designer-run.md, docs/memory/designer/legacy-editable-overview.md
