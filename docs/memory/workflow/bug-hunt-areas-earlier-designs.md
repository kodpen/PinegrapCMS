---
name: bug-hunt-areas-earlier-designs
description: Bug hunt of the "Designs moved earlier" card on Move to the Page Design Studio (legacy_earlier_designs.php): what was read, the layout-file drops fix, what was left and why
module: legacy_earlier_designs
---

## What was read?
- `includes/fn/legacy_earlier_designs.php` whole; in `legacy_to_designer.php` the ajax gate, the `earlier_convert` POST, the card and drawer wiring, Back to classic; in `legacy_to_designer_run.php` the cursor, `pg_ltd_run_step()`, `pg_ltd_run_page_parts()`, `pg_ltd_run_types()`, `pg_ltd_run_component_parts()`; `pg_ltd_closed_measure()`, `pg_designer_load_pages()`, `pg_collab_may_edit_page()`.

## What was fixed?
- The dry run of an earlier design called `pg_ltd_type_target()` without the layout file's drops, so every page drawn by its own layout file (not hosted) showed under Pages with a custom layout. Its kind got no starter layout (`pg_ltd_plan_type_kinds()`, `pg_ltd_starters_clean()`), and the run, which reads the drops, then skipped the page for lack of one. `pg_lte_plan()` now reads the drops first, as the style dry run and the run do. Test: `test_lte_plan_reads_layout_file_drops`.

## What read clean?
- Role (screen gate and `pg_lte_run_start()` refuse above Designer), the form token before the run, the ajax token, one move at a time (both cursors), a deleted or no longer Legacy design (refused at start, skipped in the run), binned pages (left out by the measure and the page load alike), held pages (same lock test in dry run and run), the before-split check and its refusals, escaping of names in the card and drawer.

## What was left, and why?
- A design moved before the frame step whose frame component still holds region nodes: the census counts its pages as left, but `page_parts` enters only components the run made and the earlier steps have no frame step, so the drawer says nothing is left. Adding a step is a behaviour change, not a hunt fix.
- A page with a tree and no `page_style`, reached through its folder's style: counted by the measure, not loaded by the dry run or the run. The move sets `page_style` on folder pages, so no such page was found in a path the hunt read.

Related: docs/memory/designer/legacy-earlier-designs.md, docs/memory/workflow/bug-hunt.md
