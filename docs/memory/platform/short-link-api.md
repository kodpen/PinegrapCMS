---
name: short-link-api
description: The short-link API routes cover the Short Links screen and its redirects (checked 2026-12-10): list, read, add, change, delete, answer code, patterns, the bin; restore stays in the File Manager
---

## Do the API routes cover what the redirects screen does?
- Yes (checked for the agent-reach plan, 2026-12-10). `/short-links` routes in `includes/api/schema.php` (`includes/api/resources/short_links.php`): list (filters, `recycled=true` for the bin), get, create, update, delete and `POST …/delete`; `pages:read` / `pages:write`; all MCP tools.
- They carry what `view_short_links.php` shows and saves: `redirect_code` 0/301/302, `is_pattern` for a `*` name, timed and one-time modes, the destination kinds, tracking code, the answer visitors get. The save checks are the screens' (`pg_short_link_redirect_problem()`): `short-link-redirects.md`.
- The 404 log (`GET /seo/not-found`) names the addresses to turn into redirects; its row says what answers now.

## What is not over the API?
- Restore from the Recycle Bin: done in the File Manager; a change to a binned link answers 409 `already_recycled`, a create on its name 409 `name_taken`. No route was added.
