---
name: workspace-flows-assist-problem-go
description: An assistant box's problem names its field; "Go to the box", the box's problem mark and the tab marks lead to the tab and control that hold it (#14738)
---

## Which field does each problem name?
- `ws_step_assist_problem_list()` (pure) gives field => sentence: assistant, instruction, memory, channel, records, in the order the panel draws them; `ws_step_assist_problems()` is its sentences.
- The flow check (`ws_flow_graph_check()`, the step loop) adds `field` to an assistant box's problem whose sentence is one of these. Other kinds carry none and open as before. The API's problem (`ws_api_flow_problem_present()`) leaves it out.
- The channel's sentence names the place as the panel does: "Choose the channel the box … reports to, in the “Report” group of “Limits and approval”."

## Where does "Go to the box" lead? (workspace_flow.js)
- `ASSIST_PROBLEM_FIELDS`, `problemPlace()`: the tab (Job = `settings`, or `limits` for the channel) and the `data-refocus` keys of the control: `assist-who-`, `assist-instruction-`, `assist-memory-pick-` (the tag select), `assist-memory-add-`, then the memory choice itself, `assist-report-`, `assist-source-`, each with the box's id.
- `goToProblem()`: the tab set, `state.refocus`, `select()` with reveal; the control focused by `refocus()` and scrolled to the middle of the panel; a disabled one (one assistant to choose) is still scrolled to.
- A press on the box's ⚠ (`.wsf-node-warn`) that does not move goes to the box's first problem with a field (`pointerPress()` `drag.warn`, `pointerRelease()`).
- A tab holding such a field carries the ⚠ (`.wsf-tab-warn`, `fg-danger`) and "Problems: n" for a screen reader.

## Why?
- #14738: "Go to the box" opened the Job tab for a missing report channel, which is the last group of Limits and approval, below the fold; the sentence named no tab. A user could not find where to choose it and could not publish.

## Where is it tested?
- `test_workspace_flow_assist_box_problem_fields` (the fields, the check's `field`), `test_workspace_flows_canvas_problem_goes_to_its_field` (Node: `problemPlace()`, and each key drawn).
- Sandbox, 2026-12-09: all five sentences at 1440 × 900 and 1082 × 1249 land on their tab, the control focused and in view.

Related: docs/memory/workspace/workspace-flows-assist-box.md, docs/memory/workspace/workspace-flows-assist-limits.md
