---
name: legacy-earlier-designs-frame
description: A design moved earlier (LE11) converts the region nodes in the frame parts its pages place: its frame step, a hand-edited part kept, the dry run counting them (#17046)
module: legacy_earlier_designs
---

## Why does a design moved earlier have a frame step?
- Architect (2026-12-20, agent channel message 4549): the earlier run also converts the region nodes in the frame parts its pages place, and the dry run counts them, so the card's count, the dry run and the run see the same nodes.
- Symptom fixed (#17046): the card showed "N pages left" for region nodes (menu, designer, ad…) inside "Main top" while the dry run listed nothing and offered no Convert; the run had only `page_parts` and `types`, which enter no frame part.
- Its steps are `pg_ltd_steps(false, true)`: `frame`, `page_parts`, `types`.

## Which frame parts does it work?
- `pg_ltd_placed_frame_rows()`: the rows the design's pages place directly whose category is a frame's (`pg_ltd_frame_category()`: `classic_style:<id>` or `classic_style:<id>:<part>`), no widget. Read from the pages, not by the design's id: a set's design places each classic style's own parts. A held page's parts count: a part is shared.

## Is a frame part edited by hand kept?
- Yes. `pg_ltd_run_frame($state, $row, $user, $rows)` reads each stored tree as it is and only puts a component or widget in a region node's place (`pg_ltd_frame_splice()`), writing the row back only when a node changed. Nothing is rebuilt from the classic style; the design row is not touched.
- No regions step runs before it, so its common regions are placed as their components there too (`pg_ltd_run_part_rows()`); a style's own run keeps `pg_ltd_frame_targets()`.

## One widget per region?
- Yes: widgets go through `pg_ltd_widget_row()` (made since the run started, same settings and name), so the frame parts and the pages share one and a resumed step makes no second row. A part already done holds no region node: a second run makes nothing.
- `page_parts` then enters the components those parts place (`$placed` starts from the same rows).

## What does the dry run show?
- `pg_lte_plan()` reads the components the pages place at any depth (`pg_lte_components()`); `pg_lte_plan_entry()` (pure, `entry['frames']`) adds the frame parts' targets to Becomes editable and their Dynamic, System, Mobile Switch and PDF regions to the code group.
- Any other component reached that holds a region node the census counts is a Skipped row by its name (`pg_lte_untouched_components()`): the run never enters a component made before it.
- Not listed: a component the run places in a region node's place that already existed and holds region nodes.

## A design moved before the frame split?
- Unchanged: its row, its one action and the refusal stay; its entry has no frames.

## Tests?
- `tests/legacy_earlier_designs_test.php`: the steps, the frame category, the entry with frame parts and Skipped components, a hand-edited part kept but for its region nodes, a second run, a design moved before the split.

Related: docs/memory/designer/legacy-earlier-designs.md, docs/memory/designer/legacy-frame-split.md, docs/memory/designer/legacy-page-parts.md
