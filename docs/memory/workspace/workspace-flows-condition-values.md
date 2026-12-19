---
name: workspace-flows-condition-values
description: A condition box comparing a value of the run (data-passing D7): the value rule, its operators, reference check, how it holds at run time, masking, the canvas picker
---

## What does a value rule hold?
- `rule.type` `value` (`ws_flow_condition_types()`): `ref` is one `{{node.<id>.<field>}}` or `{{trigger.<field>}}` (anything else is '' and a `bad_config` problem), `op` of `ws_flow_condition_value_operators()` (eq, neq, gt, gte, lt, lte, contains, empty, not_empty; else eq), `value` one line of 500.
- `ws_flow_node_texts()` gives the ref to the reference check (D4), so a later or missing box is `bad_reference`, a box that may be skipped a warning.
- Check at publish and run: no record, no rights to ask; trigger values are gated as they are read (`ws_step_trigger_values_for()`).

## How does it run?
- `ws_flow_condition_run()` reads the settled boxes (`ws_step_node_values()`) and the trigger's values, then `ws_flow_condition_value_holds()` (pure): `ws_scheduled_compare()` as text, case and Turkish i letters folded (`ws_fold()`, workspace-text-fold.md); gt/gte/lt/lte only between two numbers, so a skipped box's '' is never "less than 5" and "503" > "99".
- eq/neq also hold between two numbers written apart (`ws_flow_condition_same_number()`, #16728, #16785): run `1500`/`1500.00` is typed Turkish `1.500`, `12 TL` is `12`; a leading zero (`007`) stays text. Both sides read as the sizes do, so `1e3` is `1000` on either side; `1e999` stays text (workspace-flows-condition-hunt.md).
- Architect (2026-12-19, agent channel note 39): a value with `%` (`ws_flow_condition_percent()`) stays text for eq/neq: `12%` is `12%`, not `12`, `0.12` or `12.0%` (it read 0.12 before); a unit (`12 TL`) stays a number. Sizes: share against share by size (`12%` > `10%`, so stored `> 10%` rules work), never a share against a bare number (`12%` > `10` fails).
- Sizes (#3500, bug #3399): the run's value is a machine number when `is_numeric()` (1500), else read the site's way; the typed value always through `ws_flow_typed_number()` (flow_values.php), the one reader of typed flow numbers: in Turkish `1.000` is a thousand, `1.000,50` has decimals; `1500`, `1000.5`, `0.125` keep their value; `1.000.50` (saved before #3541) is `1.000,50`. It wraps `ws_calc_number()` (workspace-calc-numbers.md), so `1.000` is still one on an English site.
- An unreadable typed number with a size: a `bad_config` problem at publish (`ws_flow_condition_number_missing()` in `ws_flow_condition_problems()`), and `ws_flow_condition_check()` refuses it, so a flow published earlier fails the box instead of a silent no.
- Sentence: `The condition held: Step 5 › Status code is at least 500 (it was "503").`, the value named as the picker's chip names it (#3518, #3373 item 6: `ws_flow_condition_value_name()` from the run's graph: a task/approval box by its title, else label, else kind; a trigger value by the start box; the reference only when the box or field is gone), a size's number as read, the site's way (`ws_flow_typed_number_shown()`: `1.000,5`); non-editors read only "The condition held." (`ws_step_result_shown()`). `ws_flow_condition_masked()` empties `value`.
- Tests `test_workspace_flow_condition_value_*` (tests/workspace_flow_conditions_test.php), tests/workspace_flow_site_numbers_test.php (both languages).

## What does the canvas offer?
- `conditionValueRule()` in workspace_flow.js: the values of `valueGroups()` (the D6 picker's, a skippable branch marked "Empty if skipped"), the comparisons of the value's type (`VALUE_OPS`: a number's more/less, a text's contains; a switch to a text resets to "is"), a number kept as typed (#3541).
- That number is read by `ws_flow_typed_number()` on the server (a machine `1.234` would read as 1234 in Turkish). A flow saved before #3541 may hold Turkish `1,500` as `1.500` (now 1500; no migration; re-typing fixes it). The box reads the value's name (`conditionMeta(rule, node)`). Test `test_workspace_flows_canvas_condition_value_rule`.
