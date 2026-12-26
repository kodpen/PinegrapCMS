---
name: workspace-flows-choices
description: GET /workspace/flow-choices (ws_flow_choices()): what a flow editor chooses from, read from the canvas config; its part/event/type filters and those of flow-kinds and flow-templates
---

## What does it answer?
- `GET /workspace/flow-choices` (`workspace.flow_choices.get`, WorkspaceFlowChoices, `workspace:read`, an MCP tool): the lists the Flows canvas offers the application's owner, cut to their rights (GF2 of the API catch-up plan).
- Keys: `kinds` (what they may add), `events` (event start: `filter` is the config key it fills, `page_id` or `status`; `options`; `per_channel` = a column id of `channels[].columns`; `channel`; `untracked`; `outputs` = `{{trigger.KEY}}`), `channels` (columns, task fields), `start_outputs`, `subjects`, `records` (condition), `changes` (change box), `operators`, `count_operators`, `counts` (report), `repeats`, `leave`, `retry`, `hours_kinds`, `limits`.

## Where does it come from?
- The handler `ws_api_flow_choices_get()` (`api_flows.php`) calls `ws_flow_js_config($viewer, 'flows')` inside `ws_api_as_owner()` and hands it to the pure `ws_flow_choices()` (`flow_catalogue.php`): no list is built twice, so the API offers what the panel offers.
- A new list the canvas gets in `ws_flow_js_config()` reaches the API only once `ws_flow_choices()` and `ws_api_flow_choices_schema()` name it; `tests/workspace_flow_choices_test.php` lays the schema keys against the answer.

## Which records does it name to an application?
- The options of a start's filter: forms with forms:read, contact groups with contact_groups:read (`ws_change_event_filter_kind()`, `workspace-app-record-names.md`). Without the scope `options` is empty, `filter` still names the config key, and the start stays in the list. A person is offered them all.
- A flow that names one keeps it: read, saved with PATCH and checked over the API by an application without the scope, `page_id` and `status` stay as they were.
- A new filter in `ws_events_catalog()` that offers records goes into `ws_change_event_filter_kind()`.

## How is `kinds` decided?
- `ws_flow_choice_kinds()` copies `paletteItems()` and `memberKind()` of `workspace_flow.js`: never `ws_flow_kinds_not_offered()`; a role-3 member only `member_kinds`; Workspace off, none of `ws_flow_kinds_workspace()`; a box whose list is empty for the person (tables, edit tables, MCP servers, reads, list pages, groups, agents, AI, SMS, WhatsApp, assist, no-order) left out. `build` false: empty lists.
- A new palette condition in the JS goes into `ws_flow_choice_kinds()` too.

## Can a caller read a part? (#14915)
- Yes, since the whole answers were too large for an MCP tool (flow-choices ~112 KB, flow-kinds ~61 KB, flow-templates ~44 KB, each sent twice in an MCP answer). Nothing sent: the whole answer, as before.
- flow-choices: `part` (one of `ws_flow_choice_parts()`, the schema keys but build, member, workspace, which always come), `event` (one start event in `events`), `type` (one record kind in `records` and `changes`); pure `ws_flow_choices_part()`. A new list goes into `ws_flow_choice_parts()` and the route's `part` values (tested against the schema).
- flow-kinds: `kind` (`ws_flow_kind_catalogue_only()`), 404 for an unknown one. flow-templates: `key`, `category` (team, site, sales, assist, saved; `ws_api_flow_templates_only()`), and `view=short` with `area` and `search` ([[workspace-flows-ready-list]]).
- Tests: `tests/workspace_flow_choices_test.php`, `tests/workspace_answers_record_names_test.php`.

Related: docs/memory/workspace/workspace-flows-catalogue.md
