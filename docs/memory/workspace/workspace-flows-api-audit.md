---
name: workspace-flows-api-audit
description: The flows' layout, variables and return arrows over the Site API, MCP and Pinegrap AI (#15806): what each route and propose_flow takes, the MCP budget, the sandbox run through mcp.php
---

## What does the draft write take?
- `POST /workspace/flows` and `POST /workspace/flows/{id}`: `layout` (`right` or `down`; right is stored as no key), `edges` with `back` (1 to 50, a return arrow), and on the update `variables` (replaced whole). `ws_api_flow_input()` reads `layout` as a word; a list or any other word is left to right.
- The create leaves variables and leave rules to the update or the patch: its MCP tool sits near 4,096 bytes (`api/mcp-tool-budget.md`).
- `nodes` names no kinds of its own: it sends to `GET /workspace/flow-kinds`, which lists every kind, `set_variable` with its hint included. The old list named 17 kinds and went stale with each new box.
- A template refuses `layout` beside it (422 on `template`), as it refuses boxes: the template's graph keeps its own layout, variables and return arrows, and a saved template keeps them too (checked on the sandbox).

## What does the API hand out?
- Every graph (`ws_api_flow_graph_present()`) names `layout`: `right` or `down`. An arrow carries `back` only when it leads back. `WorkspaceFlowGraph` declares both.
- A run's steps carry `pass` (0 the first time); the run's graph carries the return arrow.
- `GET /workspace/flows/{id}` details list every problem code, `bad_reference`, `bad_variable`, `bad_return`, `workspace_off` and `member_kind` included.

## What does the patch take?
- `connect` with `back` draws a return arrow; connect sent again for an arrow there sets its count, or takes it away when `back` is left out (no second arrow). `remove` never reads `back`.
- `{op: declare, variable: {name, kind, start}}` adds a variable or declares the one of that name again in its place; a bad name or kind is 422 naming `changes[i]`. The draft card lists it as "Variables: name" (`ws_flow_patch_lines()`).
- `ws_flow_ai_edge()` keeps `back` (0 or none: an arrow that leads on; a count that is no number as 0, for the check to name).

## What does Pinegrap AI's propose_flow take?
- Arrows with `back`; a new flow's `variables` (`ws_flow_ai_graph()`); a change `declare` with `variable`. The tool's text names `{{var.NAME}}`. `template`, a template's key in place of boxes ([[workspace-flows-ready-list]]). Layout is not offered: it is the person's choice on the canvas; a patch is placed by the flow's own layout.
- A flow proposed through `workspace.changes.propose` keeps `variables` and `layout` (`ws_flow_draft_proposal_input()`).

## Which routes are MCP tools?
- `workspace.flow_variables.list` and `.update` since #15806; publish, run start, run now, cancel, retry and skip stay off (`api-mcp-no-tool-routes.md`).

## What did the sandbox run show? (2026-12-16)
- An application key holding workspace:read and workspace:write; `tools/list` on mcp.php offered 24 flow tools plus `workspace_tables_flow`; each was called once, writes with `dry_run` and then for real where safe. No server error, no JSON-RPC error.
- A flow made top to bottom with two Set a variable boxes and a return arrow at 5: published (from PHP, publish is no tool), run once: 6 passes of the returned boxes, the number variable at 6, the text one "pass 6"; the run's steps carried each pass.
- `check_api_answers.php --only=/workspace/flow`: 15 OK, 2 skipped (no run listed yet, the web address refused to a key).
