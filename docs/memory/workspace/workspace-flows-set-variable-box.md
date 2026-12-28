---
name: workspace-flows-set-variable-box
description: Flow variables on the editor (#15760): the Variables group under the flow's name, the "Set a variable" box (set_variable), {{var.<name>}} filled in every box and condition, a trial writes nothing
---

## Where is it?
- Engine `includes/workspace/flow_set_variable.php` (after flow_variables.php); canvas `variablesField()`, `setVariableFields()`, `flowVariables()` in `assets/js/workspace_flow.js`; tests `tests/workspace_flow_set_variable_test.php`. Store, routes: `workspace-flows-variables.md`.

## How does a person declare and correct a variable?
- The name's window (`sideFlow()`, `workspace-flows-name-window.md`) has a "Variables" group after Leaving the flow: one row a variable (name, Number or Text, "Now …" with when and by whom it last changed, or "Starts at … when the flow is published" for one the live version does not hold yet), × to remove, and "Add a variable" (name, kind, start value) for editors, up to 20.
- The declarations are `variables` of the draft graph (`graphOf()` keeps them). The values come with the flow (`variables` of `ws_flow_detail()`).
- A pencil on a row the live version holds sends a new value with the action `ws_flow_variable_set` (`ws_flow_variable_correct()`: edit access, a log line).

## What does the "Set a variable" box do? (set_variable, logic group)
- Settings `{name, op: set | add | subtract, value}` (`ws_flow_set_variable_normalize()`); the form is the variable, "Set to / Add / Subtract" (the last two off for a text) and the value, a value field that takes the run's values and variables.
- Problems (`ws_flow_set_variable_problems()`): no variable, one not declared, Add or Subtract on a text, no amount, a typed value that is no number for a number variable. A typed `1.500` is 1500 with a comma for decimals; a run's `1.500` is a machine number.
- A run (`ws_flow_set_variable_run()`): the began mark first (never twice), the value filled as given (`ws_flow_set_variable_filled()`: no word joiner after a brace is stored, #15884), then `ws_flow_variable_set()` or `ws_flow_variable_add()` (one UPDATE, the value after read back; adding 0 takes). It gives `value` after; outcomes done and failed. Tier 2 for agents.
- Left out of the quick setup (`ws_flow_quick_kinds_left_out()`).

## May a role-3 member's own flow hold it?
- Yes: in `ws_flow_member_kinds()`, which the palette follows.
- Architect (2026-12-17, #16034): a variable is the flow's own value, so setting it writes nothing outside the flow, and the run's caps hold.

## How does every box read a variable?
- `ws_step_run_values()` and `ws_flow_box_try()` put the flow's variables under `WS_FLOW_VARIABLES_KEY` ('@var'), read from the table when the box runs (`ws_flow_variables_now()`: a new draft variable gives its start value).
- `ws_step_fill_nodes()` and `ws_flow_derived_fill()` fill `{{var.<name>}}` (fallback after `|`) in the same pass as the run's values (`ws_flow_variables_around()`), so a variable's value is never read again as `{{node.*}}`/`{{trigger.*}}`. A Calculate formula takes a number variable in brackets, with the site's decimal mark (`ws_flow_variables_fill_numbers()`).
- One alone (`ws_flow_variable_alone()`) names a row, record or contact, a table cell and a table condition's value; a webhook's address takes one in its path or query, digits only (`ws_step_url_fill()`). A For each box's list, count and gathered value take no variable.
- A text variable in a Pinegrap AI box's instruction counts as words from outside for its job; a number does not (`job-outside-words-mark.md`).
- A condition on a value may compare `{{var.<name>}}` (`ws_flow_condition_ref()`), named "Variables › name". Each value list ("Add value", the condition's value) offers a Variables group; a chip reads "Variables › name".

## What do Try and a trial write?
- Nothing. Try says "Would change nothing in a try: …" with the value after; without a run a box reading a run's value says to choose one. A trial's walk (`ws_flow_trial_walk()`) gives the boxes after it the value it would have set.
