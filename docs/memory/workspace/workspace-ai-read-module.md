---
name: workspace-ai-read-module
description: Pinegrap AI's read_module (PP3b, PP3c): accounting, translations, calendars, bookings, volunteers, forms, campaigns, the team's plan and memory; app scope first
---

## What does read_module read?
- `read_module {kind, id, of_id, search, status, from, to, language, limit, cursor}` in `includes/workspace/ai_module_reads.php`. `ws_ai_module_reads_catalogue()` holds each kind's list and get route, scope and the query parameters the arguments fill.
- Accounting (`erp:read`): accounts, account statement, invoices, recurring invoices, delivery notes, quotes and the asker's quote templates, purchase orders, expenses and categories, stock levels, moves, plan and counts, one order's profit, profitability. Cash (`erp_cash:read`): receipts, tills and banks, cheques.
- Translations (`translations:read`): languages, one page's progress, strings, glossary, updates waiting, jobs and their items. Calendars: calendars, events, locations, an event's reservations. Bookings. Volunteers (`customers:read`): programmes, shifts, hours.
- Forms (`forms:read`, PP3c #17339): forms (one with its fields), fields, submissions (one by `of_id` form + `id`), a submission's replies and revisions (`of_id` form + `id` submission), the record view, application programmes and their entries. Campaigns (`campaigns:read`): e-mail campaigns, recipients, SMS campaigns, campaign profiles.
- Workspace: plan_items (`tasks:read`, today and 14 days by default, 62 at most) and memory (`workspace:read`, the request's channel or `of_id`'s).
- A list route whose path has `{id}` takes `of_id` there (`ws_ai_module_reads_path()`); a path with two ids takes `of_id` first and `id` second; limit and cursor go only to a route that declares them.
- Tool group `module` (`ws_ai_module_reads_group()`), loaded by its words or `load_tools`.

## How are scopes and rights checked?
- The kind's scope in Pinegrap AI's application first; without it the answer names the permission and Site Settings > Assistants and agents > Pinegrap AI, with the `insufficient_scope` hint (`ws_ai_module_reads_scope_refusal()`). Then `api_effective_scopes()` for the asker.
- Offered by the asker's rights: `erp`, `erp_cash`, `calendars`; translations, bookings and the Workspace kinds by scope alone. Not to an MCP alias, a flow's job or a Studio request. A closed channel reads none.
- Memory reads only a channel the asker may read and that lets Pinegrap AI in; the general memory is not read here.

## Why are the Workspace kinds not route runs?
- Every Workspace route finds its caller through `ws_api_viewer()`, which reads `api_current_app()`. A panel request has no application and must not get one. The plan and memory call the routes' own functions (`ws_events_between()`, `ws_api_plan_item_present()`, `ws_memory_index_rows()`, `ws_api_memory_present()`) with the asker as viewer.

## How are routes narrowed by the calling application read?
- Through their handlers' `_for` row functions with the asker as the owner: `workspace-ai-owner-row-functions.md`.

## What is left out?
- The rest of the Workspace plan family (my day, time, departments, commands, personal plans, meeting link) reads `ws_api_viewer()`: step PP3d, the same split with the viewer.
- `tests/workspace_ai_module_reads_test.php` fails when the function a kind runs (its `_for` row function, else its handler) calls `api_current_app()`, `erp_api_owner()`, `ws_api_viewer()` or their kin, and when an owner-narrowed kind's handler has no row function.

## Both ways?
- Claude's route is the same GET route under the same scope; for plan and memory the Workspace routes Claude already has.

Related: workspace-ai-owner-row-functions.md, workspace-ai-read-report.md, pinegrap-ai-parity-register.md, workspace-ai-reading-tools.md
