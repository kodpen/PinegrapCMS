---
name: cloudflare-purge-together
description: Purge Cache in the panel and the end of an upgrade also purge Cloudflare's cache when the site is connected and the switch "Clear it together with Pinegrap's cache" is on (CK4)
module: cloudflare_connection
---

## What does it do?
- `pg_purge_caches()` (`includes/fn/system_status.php`), behind both doors of Purge Cache (`purge_cache.php`, the System Status widget through `api.php`), asks Cloudflare to purge everything as its last step. Board G pin 3 of `cloudflare-keys-drawing.md`; owner's choice in `workflow/decisions-made-product-183.md`.
- The upgrade runner (`includes/migrations/runner.php`) asks the same when the last version's steps are done, beside `pg_schema_cache_clear()`.
- Both call `pg_cloudflare_purge_with_pinegrap()` (`includes/fn/cloudflare_connection.php`): null when not due, else ok and reason. One `POST zones/<id>/purge_cache` with `purge_everything`, time limit 8 s (connect 4 s): `pg_cloudflare_purge_send()`, shared with `cloudflare-file-not-public.md`, which this switch does not govern.

## When is Cloudflare asked?
- `pg_cloudflare_purge_due()`: a connection with a token and a zone, and the switch on. No connection, a hosted or demo site (no connection there) or the switch off: nothing is sent.
- The switch is `purge_together` in the `connect_apps` row's `options`; `pg_cloudflare_purge_together()` reads it as on when the key is missing, so a row saved before CK4 clears too. `pg_cloudflare_connection()` carries it as `purge_together`.

## What does a failure do?
- Purge Cache: "Cloudflare cache" joins `cleared` when it worked; a refusal goes to `failed` as "Cloudflare cache could not be cleared: <reason>" (`pg_cloudflare_answer_reason()`) and is appended to `message`. Nothing else stops. `purge_cache.php` escapes the message now that it can carry Cloudflare's own text; the widget prints it with `.text()`.
- Upgrade: a refusal is a Site Log line by SYSTEM with the same sentence; the upgrade ends as it would.

## Where is the switch?
- Cloudflare Tools, card "Cache", the first switch row (before "Cloudflare development mode"): "Clear it together with Pinegrap's cache", line "When Purge Cache runs in the panel or an upgrade finishes.", icon `bi-arrow-repeat`, tone blue. Action `toggle_purge_together`; it gets focus back after the redirect (`cf_purge_together`).
- `pg_cloudflare_purge_together_save()` writes only the row's `options` (the sealed token is not touched) and a Site Log line "Cloudflare's cache is now (no longer) cleared together with Pinegrap's."
- The switch is read from the row, never from Cloudflare, so it is never drawn as unread.

Tests: `tests/cloudflare_connection_test.php` (`pg_cloudflare_purge_together()`, `pg_cloudflare_purge_due()`, the two callers), `tests/cloudflare_screen_layout_test.php` (the switch and its place).

Related: docs/memory/platform/cloudflare-connection.md, docs/memory/platform/cloudflare-tools-page.md, docs/memory/platform/cloudflare-keys-drawing.md
