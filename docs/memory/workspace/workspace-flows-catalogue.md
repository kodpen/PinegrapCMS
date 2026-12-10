---
name: workspace-flows-catalogue
description: The box catalogue GET /workspace/flow-kinds (settings read from the normalizers) and GET /workspace/flows/{id}/validate (the publish check without publishing), flow_catalogue.php
---

## Where is it?
- Engine `includes/workspace/flow_catalogue.php` (after flow_versions.php); handlers in `api_flows.php`; tests `tests/workspace_flow_catalogue_test.php`. No schema, no panel use.

## What does the catalogue give?
- `ws_flow_kind_catalogue()`: every kind of `ws_flow_kinds()`, in its order: kind, label, starts, step, outcomes, outputs (key, type, label, mode), texts (a step kind's `texts`, the settings `{{node.…}}` fills), settings.
- Settings come from `ws_flow_config_normalize($kind, array())`, so a new key in a normalizer is in the API at once: type read from the empty value (text, integer, boolean, list, object); `ws_flow_setting_overrides()` sets what the empty value hides (an integer kept as '' for none: `blank`; `change.fields`, `condition.rule` objects; `report.metrics` a list of objects); `ws_flow_setting_values()` the fixed words.
- A new fixed-word setting goes into `ws_flow_setting_values()` with its normalizer's default first: the test sends every word and an unknown one through the normalizer. `schedule.repeat` alone keeps an unknown word, which `ws_scheduled_rule_input()` refuses.
- A start box also lists `tell` (every, failures, never), last: the graph's normalizer keeps it, not the box's (GF1).
- `*.key` overrides a setting on every box that keeps it (`*.retry_after`, blank integer; #14485). A text setting whose normalizer swaps an unknown word must list its words (tested).
- Typed by hand since GF1: `change.id` text (a number or one value), `assist.scope` object, `assist.never` list of objects, `assist.web` and `assist.checks` lists of text (checks are read from the instruction; sent ones are dropped).

## What does a setting's hint say?
- The route answers `ws_flow_kind_catalogue_hinted()`: Pinegrap AI's hints (`ws_flow_ai_catalogue_hints()`) with `ws_flow_setting_shapes()` over them; `hint` on a kind (what it does) and on a setting (its shape, with an example), null where the type says it. English only, like route texts.
- Shapes added for the API: `task.timeout`, `task.stage_id`, `change.fields`, `report.metrics`, `web.fields`, the assist box's areas, scope, never, web, checks, fallback, second, tokens, deciders, hours, and `*.tell` for every start box. The assist box's `hours` is when changes may be applied, not sending hours: Pinegrap AI reads that shape too.
- Detail per kind stays out of the write tools (at their 4,096 bytes): new guidance goes here, not into `nodes` of POST /workspace/flows, whose kind list in `api.php` still names 17 kinds.

## What does validate do?
- `ws_flow_draft_checks($viewer, $flow, $draft)`: the canvas's problems (graph, Workspace off, a role-3 owner's own refused boxes) and `warnings`; `ws_flow_detail()`, GET /workspace/flows/{id} (`problems`, `warnings`) and validate all read it (GF1; before, the API answered the graph's problems only).
- `ws_flow_validate($viewer, $flow)`: edit access (403 else); those checks of the saved draft; for the owner (`ws_flow_share_manager()`) and no problem, `ws_flow_publish_check()` with their rights now, its first refusal as `refusal`. `publishable` only for the owner; `checked_rights` says whether the rights were looked at. Writes nothing.
- GET, not POST: the module counts every non-GET route a write that must rehearse (`test_ws_api_every_write_rehearses`).

## Who reaches them?
- `GET /workspace/flow-kinds` (`workspace.flow_kinds.list`): any `workspace:read` caller, one page via `api_ok_list()`, or one `kind`; it names no record or person.
- `GET /workspace/flows/{id}/validate` (`workspace.flows.validate`, WorkspaceFlowValidation): `ws_api_flow_editable()`. Both MCP tools: an assistant drafts from the catalogue and checks the draft; only the person publishes.

Related: docs/memory/workspace/workspace-flows-outputs.md, docs/memory/workspace/workspace-flows-choices.md
