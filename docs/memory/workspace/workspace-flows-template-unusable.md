---
name: workspace-flows-template-unusable
description: A flow template this site cannot run stays in the gallery and the API list, dimmed, with one sentence on what to turn on; Use and POST /workspace/flows refuse it with that sentence (#16782 option B)
---

## What is decided?
- Architect (2026-12-19, agent channel note 39): a flow template that cannot be used on this site (the module, table, channel or setting it needs is off or missing) stays in the template list, drawn dimmed and not clickable, and says in one translated sentence what must be turned on to use it. The panel and the API agree; creating from it is refused with the same sentence. (#16782.)

## How is "cannot be used" decided?
- `ws_flow_template_needs($graph)` (pure, `flow_templates.php`) reads it from the boxes: `workspace`, `event:<key>` (the start's event), `metric:<key>` (a count a condition reads, or a text writes as `{{count:<key>}}`: the orders template's `sales_today`), `join` (a join start), `ai` (a Pinegrap AI box), `records` (a list page's records box, an e-mail to a contact group).
- `ws_flow_template_usable($template, $fill)` (pure): `ok`; `hidden` when an event or count the site has is one the person may not read; `off` with the first missing need's code otherwise.
- Codes and their sentence (`ws_flow_template_unusable_reason()`): workspace, store, erp, ai, records, form_rows, posts (no place to write a post, the box's own sentence), roles (no table with the columns), stock_line (`workspace-flows-start-off.md`), hand_group, assist, assist_level (a template's own `lack`, read first), update ("Update the site to use this template: …", for an event or count of a part not installed yet, a join start before its update).
- An event or count is the store's or the ERP's by `ws_flow_template_need_module()`; an event of another area that only the store lists (a reservation, a form's fee, an application, a ticket, customer rhythm, a referral) by `ws_flow_template_store_event()`: with the store off these said "Update the site" (#22474). With that module on but the event missing (bookings, reviews, cart quotes: schema-ready checks) the code is update.

## Which are still left out?
- A built-in template whose event or count the person may not read (their rights, not the site): left out, as before. A fill without `site_events` / `site_metrics` (older tests) counts every missing event or count as hidden.
- A saved template is never left out for the person's rights: publish decides, as before. It is marked off when the site lacks what its boxes need.
- The templates with the box "Complete with an assistant" (`flow_templates_assist.php`) still appear only while their job can be done: their graph needs a source and areas the site has, so there is no graph to draw dimmed. `assistant_daily` is dimmed instead, and left out for who may not build the box.

## Where is it shown?
- `ws_flow_templates_marked()` adds `usable`, `unusable_code`, `unusable_reason` to every entry `ws_flow_templates()` returns; `ws_flow_templates_for()` fills `site_events` (`ws_events_catalog()` keys while events are set up), `site_metrics` (`ws_scheduled_metrics()` keys), `modules` (store, erp) and `workspace` (`ws_enabled()`), and marks the saved templates too.
- Gallery (`templateCard()` on `offerCard()`, `workspace_flow.js`): class `is-off`, `aria-disabled`, icons, name, line and counts at .55 opacity, the sentence with a lock in place of Use; a saved one keeps edit and delete (`savedTools()`).
- `GET /workspace/flow-templates` and its MCP tool: `usable` (boolean), `unusable_code` and `unusable_reason` (null while usable) in `WorkspaceFlowTemplate`.

## How is creating refused?
- (The quick setup's recipes use the same reader: [[workspace-flows-recipe-format]].) Setup panel (`ws_flow_template_setup()`) and `ws_api_flow_from_template()` (POST /workspace/flows, a flow proposal's draft): 422, field `key` / `template`, the error the template's `unusable_reason`.

## Tests?
- `tests/workspace_flow_templates_usable_test.php`.
