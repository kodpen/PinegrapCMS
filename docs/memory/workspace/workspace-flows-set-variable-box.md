---
name: workspace-flows-set-variable-box
description: Flow variables on the editor (FX5): the Variables group under the flow's name, the "Set a variable" box (set_variable), {{var.<name>}} filled in every box and condition, Try and a trial write nothing
---

## Where is it?
- Engine `includes/workspace/flow_set_variable.php` (after flow_variables.php); canvas `variablesField()`, `setVariableFields()`, `flowVariables()` in `assets/js/workspace_flow.js`; tests `tests/workspace_flow_set_variable_test.php`. The store and its routes: `workspace-flows-variables.md`.

## How does a person declare and correct a variable?
- The name's window (`sideFlow()`, `workspace-flows-name-window.md`) has a "Variables" group after Leaving the flow: one row a variable (name, Number or Text, "Now …" with when and by whom it last changed, or "Starts at … when the flow is published" for one the live version does not hold yet), × to remove, and "Add a variable" (name, kind, start value) for an editor, up to 20.
- The declarations are `variables` of the draft graph (`graphOf()` keeps them; before FX5 the editor dropped a draft's variables on its next save). The values now come with the flow (`variables` of `ws_flow_detail()`, `ws_flow_variables_shown()`).
- A pencil on a row the live version holds asks for a new value and sends the panel action `ws_flow_variable_set` (`ws_flow_variable_correct()`: edit access, a Site Log line).

## What does the "Set a variable" box do? (kind set_variable, logic group)
- Settings `{name, op: set | add | subtract, value}` (`ws_flow_set_variable_normalize()`); the form is the variable, a "Set to / Add / Subtract" segmented control (Add and Subtract off for a text) and the value, a value field that takes the run's values and the variables.
- Problems (`ws_flow_set_variable_problems()`): no variable, one not declared, Add or Subtract on a text, no amount, a typed value that is no number for a number variable.
- A run (`ws_flow_set_variable_run()`): the began mark first (never twice), the value filled as given (`ws_flow_set_variable_filled()`: no word joiner after a brace is stored, #15884), then `ws_flow_variable_set()` or `ws_flow_variable_add()` (one UPDATE; the value after is read back; adding 0 takes, `ws_flow_variable_add_took()`, though MySQL counts no row changed). It gives `value`, the value after; outcomes done and failed. Tier 2 (reversible) for agents.
- Left out of the quick setup (`ws_flow_quick_kinds_left_out()`).

## May a role-3 member's own flow hold it?
- Yes: in `ws_flow_member_kinds()`; the palette follows that list.
- Architect (2026-12-17): a member's flow is bounded by its reach; a variable is the flow's own value, so setting it writes nothing outside the flow, and the run's caps hold.
- Symptom (#16034): a member's flow declared and read variables (its owner has edit access, `ws_flow_access()`) but could not set them.

## How does every box read a variable?
- `ws_step_run_values()` and `ws_flow_box_try()` put the flow's variables under `WS_FLOW_VARIABLES_KEY` ('@var'), read from the table when the box runs (`ws_flow_variables_now()`: a new draft variable reads its start value).
- `ws_step_fill_nodes()` and `ws_flow_derived_fill()` fill `{{var.<name>}}` (fallback after `|`) in the same pass as the run's values (`ws_flow_variables_around()`), so a variable's value is never read again as `{{node.*}}`/`{{trigger.*}}` (before #15884 a derived box and a tool's JSON arguments did). A Calculate formula takes a number variable as its number (`ws_flow_variables_fill_numbers()`).
- A condition on a value may compare `{{var.<name>}}` (`ws_flow_condition_ref()`), named "Variables › name". Every value list ("Add value", the condition's value) offers a Variables group; a chip reads "Variables › name".

## What do Try and a trial write?
- Nothing. Try on the box says "Would change nothing in a try: …" with the value after; a trial's walk (`ws_flow_trial_walk()`) gives the boxes after it the value it would have set.
