---
name: flow-quick-setup-hunt
description: Bug hunt of Flows quick setup's server side (includes/workspace/flow_quick.php): what was fixed, what read clean, what was left open
---

## What was fixed? (hunt #16772)
- An empty condition at the third level was refused ("Steps may be held at most 3 deep.") though the Summary offers that move; the depth is now checked only for a list that holds steps.
- "Only when" kept a comparison it did not know as "equals" and took a comparison of the other type (contains on a number, gt on a text); now refused with "Choose a comparison of the value's type for each condition." (`ws_flow_quick_operators()`, as the dialog's OPS).
- A comparing "Only when" with no value (or an array) was saved as "equals nothing"; now refused with "Give each condition a value to compare with."; empty and not empty keep ''.
- A sent step id `only_when<n>` or `loop_end<n>` was kept, so the setup's own boxes took other numbers and the Summary laid their problems under the wrong line; such ids are now given anew.
- Tests: `tests/workspace_flow_quick_hunt_test.php`.

## What read clean?
- Start keys (unknown, module off, kind not open to the person), step kinds, nesting and loop in a loop, box count with the setup's own boxes, duplicate and invalid ids, arrays where strings are expected.
- The chain: condition steps on yes and the rest on their last step and no; For each on each into its End box; the first outcome per kind (split and sorting AI on always); the home channel through `ws_flow_save_check()` (a channel the person reads).
- Recipes: one naming a kind the person lacks is left out whole; `ws_flow_quick_line_repeats()` on Turkish titles (İ, ı, combining dot).

## What was left open?
- `ws_flow_quick_check()` does not run `ws_flow_save_check()`'s refusals (flow count limit, BCC on a group e-mail, graph size): those show only when saving, as an alert in the Summary. The dialog ignores a refused check, so it would change nothing drawn.
