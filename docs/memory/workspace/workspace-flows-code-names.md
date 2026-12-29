---
name: workspace-flows-code-names
description: A stored code an event or a record read hands to a flow (an order's status, a return's reason, how money came): its list of names for a condition, its <key>_text for a text, where the lists are
---

## What does a flow get for a stored code?
- Two values: the code itself with `values` (code => name), so "Condition" offers a list and compares the code, and `<key>_text` beside it ("Status, in words"), which a text prints. Before, a text wrote `past_due` to people and a condition gave an empty field (#22092).
- Never change the raw value: running flows compare it. A comparison kept from before ("contains", a typed word) still runs and is still shown in the box.

## Where are the names?
- `ws_flow_code_lists()` in `includes/workspace/flow_code_names.php`: list => the function that names the codes, the one a screen of the site uses where there is one. `$coded(key, list, label)` in `ws_flow_event_outputs()` declares both values; `ws_flow_trigger_worded()` prints the name, a code without one as it is.
- A record's fields that hold a code: `ws_flow_code_record_fields($kind)` (field => list). "Read a record" gives the code and `<key>_text` from it, "Find records" offers the same names (`ws_step_records_find_choices()`); an order's payment method is stored as a word and is left as it is.
- Not every file with a list is loaded on every way into Flows (the job runner, the API): a list in a file loaded where it is needed loads it itself, its `require_once` written out whole (`functions_manifest_load_test.php` cannot follow a name put together), or the start of any flow ends in an error.

## What must a new event value do?
- `tests/workspace_flow_trigger_values_test.php` asks it of every text value: names, words, days and links are on the test's own list, all else needs a list of codes. A list the site keeps itself (subscription statuses, consent sources) is compared with the names there.

Related: docs/memory/workspace/workspace-flows-trigger-values.md, [[workspace-flows-row-cell-written]]
