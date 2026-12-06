---
name: bug-hunt-areas-vendor-api
description: Bug hunt of the Kodpen API client (includes/fn/vendor_api.php, 2026-12-06): what was read, the local-name warning it widened (.localhost, 0.0.0.0/8), what read clean and why
module: vendor_api
---

## What was read?
- `includes/fn/vendor_api.php` whole: the base address and `PG_VENDOR_API_URL`, the version value, `X-Pinegrap-Site` and `X-Pinegrap-Env`, the call options (Accept, no redirect, 4 s connect, 8 s, 64 KB cap), the refusals before cURL, the problem+json reader, the canonical site name, the local-name test.
- Its callers as far as they read the client: the licence check (`output.php`, `pg_license_map_v1()`, the card's diagnostic) and the release check and download (`update.php`).

## What was fixed?
- The licence key field's "local name" warning (`pg_vendor_api_site_local()`) missed names under `.localhost`, which browsers and systemd-resolved send to this machine (RFC 6761), and 0.0.0.0/8, the address of a server bound to 0.0.0.0 (`php -S 0.0.0.0:8000`). Such a site spent a site right with no warning. Both now warn; `localhost.example.com`, `mylocalhost` and 1.0.0.0 still do not.

## What read clean, and why no change?
- The canonical site name follows `site_host.json`'s six steps byte for byte (probed: full-width letters and dots, Latin-1 bytes, `www.` after IDN, a port after a trailing dot); any change would part from the server's own rule.
- The problem reader: a BOM, a non-object, a code not in lower case, a status outside 4xx-5xx all give null, which the callers read as unusable (asked again); a broken body is never a licence answer.
- A refusal before cURL lacks `received`/`capped`, but every caller reads them with `empty()`/`isset()`.
- `timeout` 0 or `cap` 0 would lift the limit, but no caller passes one (the package's cap is the manifest size, checked above 0).
- The refusal texts ("The site name cannot be sent…") stay English: they show only in the card's technical diagnostic beside cURL's own English errors.

Related: docs/memory/platform/vendor-api-client.md, docs/memory/platform/license-check.md, docs/memory/workflow/bug-hunt.md
