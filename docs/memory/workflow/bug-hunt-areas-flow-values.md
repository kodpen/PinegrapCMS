---
name: bug-hunt-areas-flow-values
description: Bug hunt of the flow value boxes (constants and derived value box, flow_values.php and the canvas): what was read, the two number-reading faults fixed, what was left and why
---

## What did the hunt read?
- `includes/workspace/flow_values.php` whole; the canvas's `boxValues()`, `constantsFields()`, `derivedRule()`, `derivedFields()`, `derivedFunctions()` in `assets/js/workspace_flow.js`; the readers of `ws_flow_pure_values()` (`ws_step_run_values()`, the box try in steps.php, flow_trial.php); tests `workspace_flow_values`, `_derived_calculate`, `_derived_text`, `_site_numbers`.

## What was fixed?
- Add, subtract, round and compare of a derived box read numbers with `is_numeric()` only: on a Turkish site a typed `1.000` was 1 and a run's `1.250,50` gave '' (an English `1,250.50` too), unlike the condition box (#3500). Now `ws_flow_derived_operand()` reads them as the condition box does (`workspace-flows-derived-numbers.md`).
- Calculate read a constants or derived box's machine number the site's way: on a Turkish site a constant typed `1,125` (given as `1.125`) became 1125, so the result was a thousandfold. Value boxes' numbers are now read as machine numbers (`workspace-flows-derived-numbers.md`).
- Tests in `tests/workspace_flow_site_numbers_test.php`, red first.

## What was left, and why?
- Calculate still reads other run values with `ws_calc_number()` (decided in #7016, `decisions-made-product-32.md`), so a step box's machine `12.345` reads as 12345 on a Turkish site while the condition box reads 12.345. Changing it is a decision for the architect, not a hunt's.
- A text of 9-11 digits (a phone number) is read as a Unix time by the date rules: the Unix time is the box's documented input.
- `{{date}}` in a calculate formula is filled as `2026-12-08` and read as a subtraction; the date words are meant for the date rules.
- The canvas: no fault found; the number row's keyboard (`inputMode`) follows a type change only after a redraw, which loses nothing.
