---
name: event-fields-second-permission
description: Event fields that need a permission beside the event's own (the name in credit.issued, credit.used, credit.expired): the one map, empty when queued and when sent, the flows unchanged
---

## Which fields of an event need a second permission?
- Those in `api_webhook_event_field_scopes()` (`includes/api/outbound/webhook_permissions.php`): event => field => permission. Today `name` of `credit.issued`, `credit.used` and `credit.expired`, `customers:read`. A new one is a line there.
- Without the permission the field is there and is `''`; the other fields, the customer's number too, stay. A write gives its read.
- Architect (2027-01-01): a value that names a customer goes only to an application whose own calls may read customers. PR #24164.

## When is it asked?
- At queueing, in `api_webhook_enqueue()`, for each subscription (`api_webhook_data_as_held()`): each application has its own body. A permission given later does not bring the name back into a waiting row.
- At sending, in `api_webhook_deliver()` (`api_webhook_body_as_held()`), before the signature: a permission taken away while the row waits empties the field. Send again and a sample go through it. The queue row itself is not rewritten; with nothing to empty the body goes out byte for byte.
- Both ask the permissions in force, the owner's rights included (`event-subscription-permissions-in-force.md`).

## And the flows?
- `pg_event_record()` keeps the event as it happened, so a flow reads `{{trigger.name}}` whatever an application holds.

## What must a new line bring?
- A text field of the catalogue whose description in `webhook_payloads.php` names the permission; `tests/webhook_field_permissions_test.php` checks both.

## Do other events carry a person's name or address?
- Read on 2027-01-01 over all 194 events (1,802 fields). Beside the events under `customers:read` and `users:read`, 14 do: `booking.*` (5), `queue.*` (4), `prototype.*` (3), `erp.account.created` and `erp.quote.signed`. Each goes with the permission whose GET gives the same value, so none needs a line.
- Precedent, architect (2027-01-01): an event tells no more than the application's own call. Tried on a sandbox with that one read permission: 7 of the 14 events, all five groups, 14 fields, each the same as the GET's (confirmed 1, 2027-01-01).

Related: docs/memory/api/api-webhook-event-scopes.md, docs/memory/api/api-customer-credit.md
