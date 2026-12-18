---
name: workspace-flows-derived-numbers
description: How a flow's derived value box reads the numbers it works with: add, subtract, round and compare as a value condition does; calculate reads constants and derived boxes as machine numbers
---

## How do add, subtract, round and compare read a number?
- `ws_flow_derived_operand($filled, $written)` (flow_values.php), as the condition box reads its sizes (#3500, workspace-flows-condition-values.md).
- An input written with no `{{node.*}}` / `{{trigger.*}}` in it: the site's way (`ws_flow_typed_number()`): on a Turkish site `1.000` is a thousand, `1.000,50` has decimals.
- An input filled with the run's values: a machine number when `is_numeric()` (`1.25` from a constants box stays 1.25), else the site's way (`1.250,50`, English `1,250.50`, `18%`).
- No number gives an empty value (compare: gt/gte/lt/lte 0; eq/neq compare as text).
- A number past a float (`1e309`) is no number in `ws_flow_typed_number()`, and `ws_flow_derived_number()` writes '' for INF or NaN (a sum of two huge numbers); a constants row typed so is `bad_config`. Before, add/round gave the text `INF`.
- Why: before the flow-values hunt only `is_numeric()` was read, so a typed `1.000` was 1 and a written amount gave ''.

## How does calculate read a value box's number?
- `ws_flow_pure_values()` passes the ids of the value boxes it worked out to `ws_flow_derived_calculate()` (`$machine`): their own value is read as the machine number it is when `is_numeric()`; a fallback or any other value still through `ws_calc_number()` (decision #7016).
- Why: on a Turkish site `ws_calc_number('1.125')` is 1125, so a constant typed `1,125` (given as `1.125`) multiplied a thousandfold.

## Tests?
- `test_workspace_flow_derived_reads_site_numbers`, `test_workspace_flow_calculate_reads_value_boxes_as_machine_numbers` in `tests/workspace_flow_site_numbers_test.php`.
