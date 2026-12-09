---
name: bug-hunt-areas-automation-contract
description: Bug hunt of the automation contract (2026-12-09): read against routes, events, payloads, event scopes and the Automation platform card; no fault, three test checks added
module: automation_contract
---

## Which area was it?
- `includes/fn/automation_contract.php` (`pg_automation_contract()`, `pg_automation_contract_scopes()`), the rows the Zapier, Make, n8n and Pabbly Connect apps are written from (`api/automation-contract.md`), and the "Automation platform" card of New application that ticks its scopes (`api_app_start_choices()`, `api_app_templates()`).

## What was found?
- No fault a user meets. Every row's event, route, method, scope, placeholder ids, newest-first order and search parameter matches the route table and catalogue of 2026-12-09.

## What was read and found clean?
- Each trigger's id fields against `api_webhook_event_payloads()`: `return_id` on `order.return.requested`, `form_id` and `id` on `form.submitted`, `product_id` on `stock.low`, `table.id` and `row.id` on `workspace.wtable.row.created`; each sample gives a positive id there.
- Each trigger's scope against `api_webhook_event_scopes()` (core, ERP, Workspace): every event is read under the row's own scope, so a subscription made with the card's scopes is told of it.
- The handlers behind the searches filter by their `by` parameters (`order_number`, `email`, `search`, `sku`, `barcode`, `reference_code`, `number`); `sort=placed_desc`, `sort=newest` and a table's `dir=desc` (the last row first) list the newest first; `/returns` does by itself.
- `/forms/{id}/submissions` lists complete submissions by default, as `form.submitted` announces only those, so the trigger's samples match its events.
- The card's choices: every core scope of the contract is offered by a row of `api_scope_groups()`; module scopes only while their module is on, as designed. No scope holds a `moves_money` route.

## What was added to the test?
- `tests/automation_contract_test.php` now also fails when a trigger's id field is not in its event's payload or sample, when a trigger's scope does not hear its event, and when a core scope of the contract has no permission row on the card. Each was seen red on a broken row.

## What is left?
- Nothing new. The gaps `api/automation-contract.md` names stay: no Workspace task list newest first (`newest` null), no low-stock list for `stock.low` samples, no row for `workspace.message.created`.

Related: docs/memory/api/automation-contract.md, docs/memory/workflow/bug-hunt.md
