---
name: workspace-flows-choices
description: GET /workspace/flow-choices (ws_flow_choices()): the start events, channels, record fields, counts, leave events, limits and box kinds a flow editor chooses from, read from the canvas's own config
---

## What does it answer?
- `GET /workspace/flow-choices` (`workspace.flow_choices.get`, WorkspaceFlowChoices, `workspace:read`, an MCP tool): the lists the Flows canvas offers the application's owner, cut to their rights (GF2 of the API catch-up plan).
- Keys: `kinds` (what they may add), `events` (event start: `filter` is the config key it fills, `page_id` or `status`; `options`; `per_channel` = a column id of `channels[].columns`; `channel`; `outputs` = `{{trigger.KEY}}`), `channels` (columns, task fields), `start_outputs`, `subjects`, `records` (condition), `changes` (change box), `operators`, `count_operators`, `counts` (report), `repeats`, `leave`, `retry`, `hours_kinds`, `limits`.

## Where does it come from?
- The handler `ws_api_flow_choices_get()` (`api_flows.php`) calls `ws_flow_js_config($viewer, 'flows')` inside `ws_api_as_owner()` and hands it to the pure `ws_flow_choices()` (`flow_catalogue.php`): no list is built twice, so the API offers what the panel offers.
- A new list the canvas gets in `ws_flow_js_config()` reaches the API only once `ws_flow_choices()` and `ws_api_flow_choices_schema()` name it; `tests/workspace_flow_choices_test.php` lays the schema keys against the answer.

## How is `kinds` decided?
- `ws_flow_choice_kinds()` copies `paletteItems()` and `memberKind()` of `workspace_flow.js`: never `ws_flow_kinds_not_offered()`; a role-3 member only `member_kinds`; Workspace off, none of `ws_flow_kinds_workspace()`; a box whose list is empty for the person (tables, edit tables, MCP servers, reads, list pages, groups, agents, AI, SMS, WhatsApp, assist, no-order) left out. `build` false: empty lists.
- A new palette condition in the JS goes into `ws_flow_choice_kinds()` too.

Related: docs/memory/workspace/workspace-flows-catalogue.md
