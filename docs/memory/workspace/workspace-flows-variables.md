---
name: workspace-flows-variables
description: A flow's variables, the store: graph key variables, table ws_flow_variables (11.0.328), what publishing keeps, Add as one UPDATE, the {{var.<name>}} check, the two API routes
---

## Where is it?
- Engine `includes/workspace/flow_variables.php` (loaded after flow_leave.php); routes in `api_flows.php`; tests `tests/workspace_flow_variables_test.php`. The editor's Variables group, the "Set a variable" box and `{{var.*}}` filled in runs: `workspace-flows-set-variable-box.md`.
- Owner (2026-12-15): a table of their own, one row a variable, twenty a flow (`workflow/decisions-made-schema-71.md`). A further column or table is asked again.

## How is a variable declared?
- In the graph: `"variables": [{name, kind, start}]`, normalized by `ws_flow_variables_normalize()` (start cast to its kind: '0' or ''). Name `^[a-z][a-z0-9_]{0,31}$`, kind `number` or `text` (one line, 255 characters).
- A number is a plain decimal string of up to six places, below 1e18 (`ws_flow_variable_number()`; DECIMAL(24,6) in SQL). A start value or a correction may be typed as the site writes it (`12,5`, #17818), as the editor shows it (`variableTyped()`, `variableShown()`).
- Graph check: `too_many` over `WS_FLOW_MAX_VARIABLES` (20), `bad_variable` for a wrong name, a name twice or a wrong kind (node null), `bad_reference` for a box whose texts (`ws_flow_node_texts()`) read `{{var.<name>}}` of a name not declared (`WS_FLOW_VARIABLE_PATTERN`, fallback as `{{node.*|text}}`), or put a text variable into a webhook's address.

## What is stored, and when?
- `ws_flow_variables` (flow_id, name UNIQUE per flow, kind, num_value, text_value, changed_at, changed_by person, changed_run run). Probe `ws_flow_variables_ready()`; listed in `get_tables()`.
- `ws_flow_publish()` calls `ws_flow_variables_declare()` with the version (`ws_flow_variables_plan()`, pure): a new name is written at its start value, the same name and kind keeps its value, a changed kind starts again, a name no longer declared is deleted. A draft writes nothing; a flow never published has no rows.
- `ws_flow_variable_set()` writes a value of the row's kind; `ws_flow_variable_add()` is one `UPDATE … SET num_value = num_value + ?` on a number row, so two runs at once both count; Subtract adds `ws_flow_variable_negated()`.

## How does a text keep its private mark?
- Architect (2026-12-28): on a site with content rules the mark is stored with the variable's value when a run writes private words into it, and read with it, in later runs too; no column. A text row's unused `num_value` is 1, in the same UPDATE as the text (`ws_flow_variable_set()`, `ws_flow_variable_private()`). What counts as private words: `workspace-flows-assist-values.md`.
- A run's write is judged by its words; a start value clears it. A number is never marked.
- Architect (2026-12-28): only a person clears it by a correction, on the canvas or from their own devices session (`ws_api_flow_by_person()`); an application's key or an OAuth connection writes the value and leaves the mark.
- A text from before 2026.11.0 has none.
- `ws_flow_variables_in_run()` reads value and mark together. A box that read a marked text the run then wrote over still counts (`over_private` in the step's result, an array no output shows).

## Who reads and corrects them?
- On the canvas: everybody who reaches the flow, a Can view share too; the group's help line says so. Editors correct them.
- `GET /workspace/flows/{id}/variables` (view access, `workspace.flow_variables.list`): `{data, page}`, each value a string.
- `POST /workspace/flows/{id}/variables/{name}` (edit access, dry run, `workspace.flow_variables.update`): `ws_flow_variable_correct()`, a Site Log line with the value before and after, neither where the text was marked. 404 for a name the live version does not declare, 422 on value for the wrong kind.
- Both are MCP tools since #15806. The draft update takes `variables` as a part (replaced whole), the create does not; the patch declares one with `declare`: `workspace-flows-api-audit.md`.
