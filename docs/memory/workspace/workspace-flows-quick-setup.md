---
name: workspace-flows-quick-setup
description: Flows quick setup server (flow_quick.php): catalogue of areas, starts, step groups, recipes; the choices the dialog sends; how they become a draft graph; the panel action
---

## What is it?
- A flow built by choices: a start, an optional "Only when", steps one after the other, a summary (owner, 2026-11-12, #8950, `workflow/decisions-made-workspace-20.md`). Code `includes/workspace/flow_quick.php`; tests `tests/workspace_flow_quick_test.php`; the drawing against the boxes: `workspace-flows-quick-setup-map.md`.
- It only creates: `ws_flow_quick_setup()` saves a new draft (`ws_flow_save()`), with publish also `ws_flow_publish()`; a refused publish keeps the draft (`publish_error`).

## What does the catalogue give?
- `ws_flow_quick_catalogue($fill)` (pure, filled by `ws_flow_quick_for()`): `areas` (key, label, icon, part top/site/other for the rail's lines, starts), `starts` by key, `groups` (key, label, kinds), `recipes`, `limits` (60 boxes, 5 conditions, depth 3).
- A start key is `event:<event>` or a start box kind. A start: kind, event, label (the "when" sentence or box label), name, record, read (Read a record's record and id, or null), fields `trigger.<key>` / `record.<key>` for "Only when" (none for row and web).
- Areas (`ws_flow_quick_areas()`): every catalogue event and start box in one site/other area, Often used repeats six (a test fails for a new one without). Groups (`ws_flow_quick_groups()`): every step kind in one group or in `ws_flow_quick_kinds_left_out()` (End, End for each, value boxes, Complete with an assistant); a new box kind (WA7's `whatsapp`) gets its line there.
- Recipes (`ws_flow_quick_recipes()`): key, title, help, note, icon, fits (start keys, or `record` for any start about a record), steps as the dialog sends; one with a kind the person lacks is out. `ws_flow_quick_recipes_for($catalogue, $key)` filters by start.
- The dialog drops what the palette drops (`PGWsFlow.boxOffered()`).

## What do the choices look like?
- `start`, `config` (the start box's; an event start keeps its event), `only_when` [{field, op, value}] (op of the field's type, `ws_flow_quick_operators()`; `flow-quick-setup-hunt.md`), `steps` [{kind, config, id?, label?, steps?}] (label: its title, 160), `name` ('' takes the start's label), `channel_id` (home), `publish`.
- Only a condition or a For each box holds steps; no loop in a loop, none empty, at most 3 deep.
- A sent id is kept when it is a box id not yet taken and not `start`, `read`, `only_when<n>`, `loop_end<n>`; else `step1`, `step2`… in order.

## How do the choices become a graph?
- `ws_flow_quick_graph()` (pure): `start`; `read` (record_get of the start's record) when a condition or a step reads `{{node.read.…}}`; one condition box (`only_when1`…) per condition, chained on yes; then the steps, each in the next column (256 apart), a held step 112 lower per depth.
- A step leads to the next on its first outcome (task done, approval approved, wait done); a sorting AI box on always (`ws_flow_quick_on()`).
- A condition's steps follow on yes, and what comes after follows its last step and its no (a join, `ws_flow_walk()`); a condition with no steps lets the rest follow on yes only.
- A For each box's steps follow on each into an End for each box it places (`loop_end1`…), which the rest follows on done.
- Refusals name the part (`start`, `steps`, `only_when`); a box's missing settings are draft problems.

## Who may use it?
- Whoever builds flows (`ws_flow_builder()`); a role-3 member only `ws_flow_member_kinds()` (starts manual, schedule, event, no_order); staff also join, row (a table to start on), mention, web; no_order by `ws_flow_no_order_refusal()`.

## Where is it wired?
- Panel action `ws_flow_quick_setup` (`workspace/actions.php`, `panel/actions.php`): answers the flow, `published`, `publish_error`; `ws_flow_quick_check` saves nothing (`…-summary.md`).
- `ws_flow_js_config()` mode flows serves the catalogue as `quick` to builders. The dialog and its ways in: `workspace-flows-quick-setup-rules.md`.
