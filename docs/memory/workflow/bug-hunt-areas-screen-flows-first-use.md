---
name: bug-hunt-areas-screen-flows-first-use
description: Screen hunt of the Flows screens after plan flows-first-use FF1-FF4 (2026-12-03, PR #13120): List view, run card, Quick setup's Summary, untitled box names; four faults fixed
---

## Which area was it?
- The Flows screens as plan flows-first-use (FF1 #12915, FF2 #12911, FF3 #12923, FF4 #12944) left them: the editor's List view, a run's card, Quick setup's Summary and the names of boxes with no title.
- Left alone: the "Complete with an assistant" box (plan flows-assist-box, `flow_assist_box.php`, `assist_jobs.php`).

## What was opened?
- On the sandbox (admin, Turkish panel), at 1440, 800 and 390 px, light and dark: the flows list with four flows; Quick setup from "When an order is placed" with the recipe "Open a task, tell me", Notify people with nobody chosen, a hand-started flow with a For each and nothing in it.
- The saved draft on the canvas and in the List view, with a box open; a hand-started flow of two untitled Notify people boxes and a task, published and run, its run on the canvas and in the List view; Try to the end on the canvas and in the List view; the bar from 1440 to 700 px.

## What was fixed? (PR #13120)
- List view: a box with a problem had no red outline (its canvas card has one). `drawAll()` marked the problems before the List was drawn; `drawOutline()` now marks them itself. Test `test_workspace_flows_canvas_outline_marks_problem_boxes`.
- Canvas: a run opened with its waiting box fitted under the run's card. `fit()` (canvas core) takes the adapter's `covered()` and fits the boxes beside the card (`workspace-flows-canvas-tools.md`). Test in `test_graph_canvas_viewport`.
- Quick setup: a task step's Priority list was empty. `formBoot()` handed a form outside the canvas no priorities. Test `test_workspace_flows_canvas_form_outside_keeps_the_priorities`.
- Quick setup's Summary said "Your flow is ready" for a loop with nothing inside, then refused on Start. It now marks the loop (`workspace-flows-quick-setup-summary.md`). Test `test_workspace_flow_quick_js_empty_loop_marked`.

## What was read clean?
- The Summary names a lacking step as the server's problem does ("Notify people box needs the people to tell"); the run card beside the List view's rows from 768 px; the Try panel and failure texts name untitled boxes by kind; the bar keeps Publish and ⋯ on its first row down to 768 px; no console error on any state.
- Left as built: a title holding a record placeholder (`{{record_title}}`) shows it as written on the card, the List view and the Try panel, the way titles with placeholders are drawn everywhere; two untitled boxes of one kind read alike in the run card's list and "Connect to…", as `nameOf()` names them.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-flows-editor-fit.md, docs/memory/workspace/workspace-flows-quick-setup-summary.md
