---
name: flows-first-use
description: Plan (owner 2026-12-02): what a first flow meets on the Flows screens; four steps FF1-FF4: box names, the editor's List and run views, Quick setup's Summary, words
priority: 6
---

## What is asked?
- Owner (2026-12-02, agent channel): "akış ekranlarınıda kontrol et". The tour built a flow with Quick setup from a recipe and one started by hand, tried, published and ran them, wide and at 375 px.

## What was seen?
- A box with no title is called by its id where people read: the Try panel lists "start", "step1", "step2". `ws_flow_box_name()` (label, else id) also names the box in the failure notices, the dashboard's flows card, the activity log and the API's steps. Quick setup's recipes make boxes with no title, so a first flow shows it.
- The editor's List view, the default under 768 px, heads an untitled box with its kind alone: two "Send an e-mail" boxes read the same. The canvas card shows the box's short line there (`fillBox()`: title, else `metaOf()`); `outlineTitle()` does not.
- A run shown in the List view from 768 px: the run's card (`.wsf-side`, absolute, 320 px) lies over the right end of every row.
- On a canvas box the Try or run state badge cuts the kind's label. About 800 px wide the bar of a published flow wraps: Publish and ⋯ alone on a second row.
- The flows list has a 48 px empty band above it: the generic `.table` top margin reaches `.wsf-flow-table`.
- Quick setup: a step whose needed setting is empty (Notify people, nobody chosen) passes; the Summary still says the flow is ready and offers "Start the flow"; only the toast afterwards says it was saved as a draft with problems.
- An order-started flow tried before any run has no record; its e-mail boxes read Done in green while their note says there is nobody to write to.
- Words: the e-mail box's short line is the recipient alone; the Run box always speaks of tasks; some start cards repeat their title as their second line.

## Which rules hold?
- A box is named as the canvas names it, `nameOf()` and `ws_flow_box_names()` (`workspace/workspace-flows-problem-names.md`): title, else the kind's name. An id shows only where the id is the subject (`duplicate_id`, `bad_id`) and as the API's `node_id`.
- Quick setup still lets an unfinished step through and saves a draft (`workspace/workspace-flows-quick-setup.md`); the Summary says so before the button is pressed.
- The Try's record stays a run or a customer (`workspace/workspace-flows-trial.md`).

## Which steps?
- FF1 (S) A box with no title is named by its kind wherever people read it. PHP only.
- FF2 (M) The editor and the list: List view heads, the run's card beside the rows, the state badge, the bar's wrap, the list's gap. Opened on a sandbox.
- FF3 (M) Quick setup's Summary says what a step lacks and that the flow will be a draft. Opened on a sandbox.
- FF4 (S) Words: the e-mail box's short line, the Run box, the start cards. Opened on a sandbox.

## Which order?
- FF1, FF2 and FF3 can run together: they share only `backend.src.css` (FF2 the `.wsf-` rules, FF3 the `.wsf-quick-` rules). FF4 works in `workspace_flow.js` and starts after FF2 has landed.
- Details: `flows-first-use-steps.md`.

## What is left out?
- "Go to the box" focusing the field a problem names: a problem carries no field, and every kind's problem function would have to name one.
- Try with a stored order as its record: an event's values exist only when it is sent (`workspace/workspace-flows-trial.md`).

## What waits for the owner?
- Nothing.

## Close-out
- Each step corrects the memory of what it changed: FF1 `workspace/workspace-flows-problem-names.md`, FF2 `workspace-flows-canvas.md` and `workspace-flows-list.md`, FF3 `workspace-flows-quick-setup-summary.md`. The worker of the step that lands last deletes the two plan files.

Related: docs/memory/workspace/workspace-flows-overview.md, docs/memory/workspace/workspace-flows-problem-names.md, docs/memory/workspace/workspace-flows-quick-setup-summary.md
