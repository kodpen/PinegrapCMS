---
name: system-status-webhooks-tile
description: System Status Webhooks tile: which subscription counts as active (the dispatcher's own test, expiry included), the row labels, when the tile is red, amber, green or grey
module: system_status
---

## Which subscription does the tile count as active?
- Only one the dispatcher would send to: status `active` and an application that `api_webhook_app_usable()` accepts (active, not past `expires_at`, its owner not disabled or deleted). `pg_system_status_webhook_row()` in `includes/fn/system_status.php` decides each row; test `system_status_webhook_row_test.php`.
- Symptom (#16322, PR #16326): the query read `api_apps.status` but not `expires_at`, so an expired application's subscription was counted "Active" in a green tile while nothing was delivered.

## How does a row read?
- `failing` → "Failing" (red), `disabled` → "Stopped" (grey), first, whatever the application.
- Application gone or switched off → "No application" (red); past its expiry date → "Application expired" (red, Turkish "Süresi doldu", short so the row fits at 390 px); a key whose owner is disabled or deleted → "Owner unavailable" (red); else "Active".
- The address shows scheme and host only (`pg_ops_alert_mask_url()`): the path can carry a secret.

## What colour is the tile?
- Red "N not delivering" when a subscription is failing (full weight off the score); amber "N undelivered" for given-up queue rows (`webhook_id > 0`, half weight); green "N active"; grey "N stopped" (no score) when nothing is delivered to any subscription. No subscriptions: no tile.
- The checks are cached ten minutes, and an expiry passes without a save, so the tile can lag an expiry by that long.

Related: docs/memory/api/api-webhook-queue.md, docs/memory/platform/system-status-check-rules.md
