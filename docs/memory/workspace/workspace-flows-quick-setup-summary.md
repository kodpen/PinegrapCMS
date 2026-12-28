---
name: workspace-flows-quick-setup-summary
description: The quick setup dialog's Summary stage (QS4 #9315): steps in order with moves, a held step indented, the dry check's marks of what a step lacks (FF3), name, the main button, what it sends
---

## What does it show?
- `drawSummary()` in `assets/js/workspace_flow_quick.js`: the start (its area's icon, its sentence, the "Only when" lines, a pencil back to Start), then every step in order, a condition's or loop's steps indented 30 px per level (`--wsf-quick-depth`).
- A step's line: its kind tile, its title or kind name, the canvas's own short line for the box (`PGWsFlow.boxMeta()`, `metaOf()`), and its buttons.
- Below: "Add a step" (back to the kinds, the step added at the end), "Name of the flow" (placeholder the start's sentence, 160) and "Start working when saved" (on by default).

## How does it say what a step lacks? (FF3, PR #12923)
- Drawn for choices not asked about yet, the Summary sends them to `ws_flow_quick_check`: the graph `ws_flow_quick_setup()` would make, asked of publishing's own `ws_flow_publish_check()` as a flow with id 0; every fault with its box id, a refusal of the whole flow (its home channel) under the start. Nothing is saved.
- One question, one answer: never a second list of checks for the Summary. It asked the draft's problems alone before, so a status not chosen read "Your flow is ready" and the start was refused (#21206). Test: `tests/workspace_flow_quick_publish_test.php`, every recipe with each field left empty.
- The key asked (`pure.checkKey()`) is start, config, "Only when" and steps; the name and the switch are not asked about. An answer for other choices than those shown, or a refusal, changes nothing drawn.
- `pure.marks()` lays the problems on the lines: a step's under it, `start`, `read` and `only_when…` under the start's line, a loop's `loop_end<n>` under the n-th loop. Each text in the warning tone (`.wsf-quick-lack`, `--pg-tone-amber`); the line's pencil opens its setting.
- With any problem the lead reads "Your flow will be saved as a draft" and "It stays a draft until the marked steps are filled…", and the main button "Save as a draft" whatever the switch says; it then sends publish off.
- A loop with nothing inside, which the save and the check refuse, is marked by the dialog itself (`pure.heldMarks()`): its line says so, the lead reads "Your flow cannot be saved yet".

## How is a step moved? (`pure.moves()`, `pure.move()`)
- Up and down among its siblings; into the condition or loop just above it (the end of its steps); out of the one holding it, right after it.
- Into is offered only within `limits.depth` (3) and never puts a loop inside a loop, as `ws_flow_quick_steps_read()` refuses both. The focus stays on the same button of the moved step, or its pencil.
- "Remove this step" (in the step's setting) leaves a removed condition's or loop's own steps in its place (`pure.remove()`).

## What does it send?
- `ws_flow_quick_setup` with `pure.sent()`: start, config, only_when, steps (id, kind, label, config, steps), name, channel_id (`options.home`), publish.
- "Start the flow" (or "Save the flow" with the switch off) sends publish as the switch says, "Save as a draft" (a step marked) never; "Open on the canvas" always sends a draft.
- A loop with nothing inside is stopped before the request (`pure.emptyLoop()`). A refusal shows as an alert in the Summary, focused; both buttons stay disabled only while the request runs.

## What does the opener get?
- The dialog closes first (`pgUI.dialog.hide()`, `ui/dialog-result-after-close.md`), then `options.onDone({ flow, published, publish_error, open })`; without onDone the page goes to `workspace_flows.php?flow=<id>`. The ways in (QS5) give onDone.

## What was checked?
- Node tests of moves, removal, the sent shape and the marks (`tests/workspace_flow_quick_js_test.php`), PHP of the check's answer (`tests/workspace_flow_quick_test.php`); opened on a sandbox, light, dark, 390 px.
