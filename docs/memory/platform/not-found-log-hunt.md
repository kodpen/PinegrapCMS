---
name: not-found-log-hunt
description: Bug hunt of the 404 log (2026-12-17, #16144): a one-time link's token kept out of the log, the dashboard card's Recycle Bin state; what read clean, what is left
module: not_found_log
---

## What was fixed?
- A one-time short link's address is its token. A link whose page or file was deleted, or which sits in the Recycle Bin, answered its token address with a 404, and the log kept the token where every manager, the dashboard card and `GET /seo/not-found` read it.
- Now a name of the token's shape (`pg_not_found_log_token_shaped()`, 43 URL-safe base64 characters) is looked up by its hash (`pg_not_found_log_token_named()`, as `router.php` reads it) and not recorded; the daily sweep removes such rows recorded before (`pg_not_found_log_token_rows_sql()`).
- The dashboard's 404 card showed neither Redirect nor a state for an address a short link in the Recycle Bin holds; it now says "In the Recycle Bin" (left open by `not-found-redirects-hunt.md`).

## What read clean?
- Sandbox, 1440 and 390 px, light and dark: the log with a row of every state (short link, gone link, binned, wildcard, page answers, Turkish letters, a 191-character name, a long referrer, nothing answers) and the dashboard card; no PHP notice, no console error, no page scroll. The toolbar's view switcher scrolls inside the toolbar on a phone, as on the short link list.
- Create redirect with a Turkish and a 191-character name fills the name, 301 and the way back. Clearing and deleting post with the token; the gate is managers and up.
- The write's UPDATE placeholders and the stale-row restart, the row cap, the search's escaping, the referrer (no user part, query or fragment kept).

## What is left?
- A token of a one-time link whose row was deleted for good is still recorded: nothing tells it from a name, and it opens nothing.

Related: docs/memory/platform/not-found-log.md, docs/memory/ui/dashboard-v2-notfound-card.md
