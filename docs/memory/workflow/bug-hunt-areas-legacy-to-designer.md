---
name: bug-hunt-areas-legacy-to-designer
description: The bug hunts in the move to the visual designer (2026-11-27, with Back to classic; 2026-12-05, #13817, planning and run): what was fixed, what was read clean, what is left
---

## Which area was it?
- 2026-11-27: `includes/fn/legacy_to_designer.php`, `_plan.php`, `_run.php` and `legacy_to_classic.php`, with the move screen's Back to classic POST.
- 2026-12-05 (#13817): `includes/fn/legacy_to_designer_plan.php`, `_run.php`, the move screen `legacy_to_designer.php` and their tests. #13790 (a System layout page and Convert to design elements) waits on a decision and was left alone.

## What was fixed on 2026-11-27?
- The dry run listed under "Page types" pages whose System region sits in a shared part; now `pg_ltd_frame_page_system()` asks the split.
- Two page type widgets with the same name and settings were shared; `pg_ltd_widget_row_where()` compares the layout.
- Back to classic read a run's `origins` for whatever design the page sat in; the record now names its run's design.

## What was fixed on 2026-12-05?
- The `types` step never converted a page drawn by its own layout file: the run's facts had no `dropped`, so `pg_ltd_type_target()` said `file`, silently. It now reads `pg_ltd_type_file_dropped()` first (`legacy-types-step.md`).
- A set's `origins` were written only after `set_pages`; a request cut off inside it lost them, and `page_parts`, `types` and Back to classic skipped those pages. Now kept in the cursor before each move (`legacy-set-run.md`).
- The dry run read a folder page's page regions in the collection of the page's own style, which it has none of before the move, so their regions were missing from "Regions inside the pages". It reads the moved style's collection.
- A layout file page with no starter layout was reported as "its layout has pieces that have no design element"; `pg_ltd_type_kept_reason()` names the missing starter.

## What was read and found clean?
- The cursor, steps, skips and set resume; widgets and components found again; the page region splice; the frame split and the origin by frame; refusals, revision, token and running-move check (2026-11-27).
- Sets' asset rows and their kept inline rows, set names, the set design's recovery, the convert script's starters and their check, the kept reports and "Open the design", a demoted designer ending the run (2026-12-05).

## What is left?
- A style moved alone folds its body classes only onto the pages given the frame tree and the folder pages; a page that kept a tree of its own does not get them.
- Back to classic takes the tree off a page that had a tree of its own before the move (kept in History).
- Whether a System region counts as page content in the frame split is a product question.
- The dry run's "N writes" does not count the `types` step's widgets and page saves.
