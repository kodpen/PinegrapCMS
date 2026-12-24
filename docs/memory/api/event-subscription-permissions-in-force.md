---
name: event-subscription-permissions-in-force
description: An application's event subscriptions are never sent more than its own calls may read: asked at queueing and at sending, the Events tab line, the bell line
---

## What may a subscription be sent?
- Never more than the application's own calls may read at that moment (architect, 2026-12-24; PR #20160).
- An event goes out only while the permissions in force hold `webhooks:manage` and the scope that reads the event's data (`api-webhook-event-scopes.md`). They come from the reader the calls use: `api_effective_scopes()` with `api_load_owner()` (`includes/api/owner.php`, loaded without `auth.php`).
- Asked twice, in `api_webhook_enqueue()` and in `api_webhook_deliver()`: `api_webhook_scope_lost(api_webhook_app_scopes($app), $event, $map)` in `includes/api/outbound/webhook_permissions.php`. A waiting row that lost its permission is dropped.
- The owner is read once a request, and only when a subscription listens to the event.

## Who may own an application with subscriptions?
- An administrator or a designer: only they may hand on `webhooks:manage` (`api_owner_scopes()`). The owner of an application cannot be changed on any screen.

## And a person's connection (OAuth, team devices)?
- It never holds `webhooks:manage` (`api_device_scopes_adjust()`, `pg_oauth_ceiling()`), so it makes no subscription and one under such an application is sent nothing.

## What is shown, and when does it start again?
- Nothing is deleted. The Events tab and the Event notifications card show the pill "Not delivered" and one line with the way out: give the account its role back, or create the application again from an account that has the right. Send again and Send a sample are hidden and refused then (`api_webhook_hook_state()`).
- A permission the application itself was not given keeps its own line with "Open Permissions"; a module that is off is named as such.
- System Status' Webhooks tile says "Not delivered".
- With the right back the next event is delivered; what was skipped or dropped is not sent afterwards.
- New subscription and Send a sample are refused with the same sentence (`api_webhook_panel_refusal()`).

## What does the bell say?
- One line to the administrators the first time per subscription, kept while its row is: action `webhook_owner` when the owner lacks the right, `webhook_scope` when the application was not given it. `form_id` is the subscription, `order_id` the application, `title` the scope; no column was needed.
- None for a module that is off or a connection: there is nothing to repair on the application.

## Tests?
- `tests/webhook_permissions_in_force_test.php` runs the real queueing and delivery in a process of its own (`tests/helpers/webhook_owner_run.php`).

Related: docs/memory/api/api-webhook-event-scopes.md, docs/memory/api/application-access-row-state.md
