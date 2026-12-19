---
name: marketplace-webhook-receiver-hunt
description: Bug hunt of marketplace_webhook.php and the job's acceptance pass (2026-12-19): what was fixed, what read clean, what was left.
---

## What was fixed?
- A Trendyol body that is one bare package under the older field name (`id` with `lines`, no `shipmentPackageId`) was answered 200 and dropped; a body that is a list of packages too. Both are read now (`mp_trendyol_webhook_is_package()`); a list entry with no package number and lines is left out.
- `mp_sync_approve_pending()` used the account the job loaded before its first pull. Auto-accept switched off, or the account paused, during a long pull still accepted up to 50 packages on the marketplace. It reads the account again (`mp_sync_approve_account()`: gone, not `active` or no `auto_approve` → nothing accepted).
- The same staleness was left in the pull itself: `mp_sync_orders_account()` passed the loaded row to `mp_sync_approve()`, so the packages a pull imported were still accepted (an outgoing Trendyol accept) after auto-accept was switched off or the account paused (bug #16693).
- Fix: the account is read once after the pages are walked, before the import loop (`mp_sync_approve_account(mp_account())`; no read when the pull brought nothing), and null accepts nothing (PR #16701). Once per pull, not per package, so `mp_sync_approve()` itself still trusts the row it is given.

## What read clean?
- Status order 405, 429, 404, 403, 401, 413, 400, 200 matches `marketplace-webhook-receiver.md`; only the 401 calls `mp_webhook_offence()`, and `waf_register_offence()` itself skips allow-listed and uncounted addresses. A retired key's 403 is not counted.
- Key read: empty stored key never matches; the Basic password keeps its colons (`explode(':', …, 2)`); a malformed Basic header or one with no colon gives ''; `hash_equals()` gets two strings.
- Body: a `Content-Length` over 4 MiB is refused before reading; without one, at most limit + 1 bytes are read. Not JSON or a JSON scalar → 400; an empty page → 200 with zero counts; a package with no lines fails on its map row and still answers 200.
- Same package twice (two webhooks, or a webhook and a pull): the unique key on the map row makes the loser a skip; a second cancel answers `already` and returns no stock. Cancellations first and newest copy kept per package, as in the pull.
- `last_success` / `last_error` untouched; no network call in the request; the global firewall limit (300 a minute) registers no offence. Values from the body drawn on the Imported orders card go through `h()`.

## What was left?
- A Cancelled copy arriving while another request still writes the Created order (map row `importing`, no order yet) only updates the row's status; the order stays live until a later copy (the next pull reads it) cancels it. A narrow race, not fixed.

Related: docs/memory/commerce/marketplace-webhook-receiver.md, docs/memory/commerce/marketplace-order-import.md
