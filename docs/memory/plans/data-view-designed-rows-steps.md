---
name: data-view-designed-rows-steps
description: Steps DR1-DR6 of plans/data-view-designed-rows.md: the site's designed rows, JSON output, starter and opt-in, the column binding list, the canvas rows, starters and close-out
---

## Which steps are there? (claim as `[plan:data-view-designed-rows] DR1 — …`)
S under 400 product lines, M about 1,000. One step at a time, in order. Screens in words: `plans/data-view-designed-rows-screens.md`. Memory: `designer/data-view-widget-rows.md` (new), the four `data-view-widget*.md` corrected.

- DR1 (M) `free`: the site prints designed rows (no editor change).
  - `show: 'rows'` in `pg_data_view_check()`, with `sort` (an open column) and `dir`; default today's label order.
  - `_render_system_widget_data_view()` reads `pg_data_view_rows()` (every Site access state as now), shapes each cell as the table does (`pg_data_view_cell_text()`, drawn language), repeats the main loop through `_split_widget_tree()`.
  - Row tokens `__data_col_<column id>` (open columns only); static `__data_head_<id>` (column name), `__data_title`, `__data_more_rows`; flags `has_data_rows`, `no_data_rows`. Placement ids and position tokens; no edit pencil.
  - Tests: a closed column's token empty and its name absent, a refused reader gets no layout, escaping once, 100 rows, both languages, `show: 'table'` output unchanged.

- DR2 (M): JSON output (owner 2026-12-19, message 3998), on DR1's renderer.
  - `show: 'json'` prints only the rows as JSON; `json: 1` on a chart, ready table or designed rows adds the same JSON after the view. Shape, escaping, rules: `plans/data-view-designed-rows-json.md`.
  - The panel's "JSON only" segment, the "Also add as visible JSON" switch with its risk note, the canvas mark (`-screens.md`).
  - Tests: a closed column never in the JSON, a refused reader gets no script, `</script>` in a cell stays inside, staff line never in the JSON, the row limit and filter, the cache rule as for the view.

- DR3 (M): starter and opt-in. "As designed rows" and "As a ready table" in "Show as", the "Design the rows" button, the starter in its three places (PHP tree, `_buildStarterTree()`, server fallback). The one-loop rule and delete protection hold for the loop.

- DR4 (M): the column binding list. Bind Data's column groups (`_swBindTokenOptions()`, `_swBindLabel()`), the panel's "Columns" as a binding list, "Sort by" and "Direction". A part reading a column no longer open turns the band amber and fades; `_sdDataViewFit()` keeps bindings, never deletes a part.

- DR5 (M): the canvas. The card shows the first real row read for the person designing, hatched sample rows after it up to the limit (`_sdLoopCopyCount()`), real rows replacing them; `data_view` joins `_SD_GHOST_TYPES` and the server's ghost list together. Samples by column type until the answer comes. Tests under Node for the sample shaping.

- DR6 (S): two gallery starters, "Data cards" and "Data list" (`designer/widget-starters.md`); `tools/check_canvas_samples.php` and `check_bindings.php` accept the column tokens; memory written, this plan deleted.

## What does each step test?
- Pure functions red first (`tests/data_view_rows_test.php`), the twins under Node; from DR3 a logged-out live visit and Preview in both visitor states on a sandbox.

Related: docs/memory/plans/data-view-designed-rows.md, docs/memory/plans/data-view-designed-rows-screens.md
