---
name: config-keys-to-settings
description: Plan (owner 2026-12-06): the Unsplash key and the Cloudflare token move from config.php constants to Connections; Cloudflare Tools is narrowed; steps CK1 to CK4
priority: 6
---

## What is asked?
- Owner (2026-12-06): what only `data/config.php` holds moves into Settings, the Unsplash and Cloudflare keys first; database credentials, `ENCRYPTION_KEY` and the like stay in the file. Decisions: `workflow/decisions-made-product-181.md`, `-183.md`.
- No site defines the four constants, so nothing is carried over: `UNSPLASH_ACCESS_KEY`, `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_ACCOUNT_ID` are no longer read after their step.

## Where is it drawn?
- `platform/cloudflare-keys-drawing.md`: boards A to F the two Connections rows and their pages, G the narrowed Cloudflare Tools, H what leaves it. A step builds every line of its boards and ticks them in its PR's "Screen check".

## Which rules hold for both keys?
- Kept in a `connect_apps` row (provider `unsplash`, `cloudflare`), as the SMS accounts are: no schema step.
- The row's own page on Connections follows Figma's page: cards "Status", "Connection details", "Where it is used"; removal is "Disconnect" in "Status".
- Every text through `lang()`, Turkish by `tools/tr_add.php`; sentences that send the reader to `data/config.php` for these values are rewritten to name Connections.

## Which steps?
- CK1 (S, `free`) Unsplash on Connections: boards A, B.
- CK2 (M, after CK1: same file) Cloudflare on Connections: boards C to F.
- CK3 (M, after CK2) Cloudflare Tools narrowed: boards G, H.
- CK4 (S, after CK3) Purge cache clears Cloudflare's cache too: board G pin 3.
- Each opens its screen on a sandbox, 1,440 and 390 px, light and dark. Detail: `config-keys-to-settings-steps.md`.

## What is not in this plan?
- The other constants of `data/config.php` (the `ECOMMERCE_*` behaviour switches, the ERP series, `OPEN_GRAPH`, the SEO values): a later round the owner opens.
- Constants read before the database connects (`SET_ERROR_REPORTING`, `PAGE_CACHE_TTL`, `TRUST_PROXY_SSL_HEADERS`, `DB_UNAVAILABLE_BACKOFF`), those that open a door on the server (`PHP_REGIONS`, `PDFTOTEXT_PATH`, `XSENDFILE`, `ALLOW_INSECURE_UPDATE_TLS`) and the operator's (`PG_HOSTED`, `PG_DEMO`, `EDITION`) stay in the file.

## Close-out
- The architect moves what lasts into `platform/` (the connection, the page's cards) and `core/init-constants-and-config-file.md`, tells the owner, and deletes the plan files.

Related: docs/memory/plans/config-keys-to-settings-steps.md, docs/memory/platform/cloudflare-keys-drawing.md, docs/memory/workflow/decisions-made-product-181.md, docs/memory/workflow/decisions-made-product-183.md
