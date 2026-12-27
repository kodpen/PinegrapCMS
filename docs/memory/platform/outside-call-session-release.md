---
name: outside-call-session-release
description: Panel pages that call an outside service let the session go first: the rule for a new one, the pages, what was not changed, what guards it
module: session_release
---

## What is the rule for a new panel request?
- A panel request that calls an outside service lets the session go before the call: `pg_session_release()` once the user, the right and the token are checked and every value it needs from the session is read, `pg_session_settle()` before the redirect or the answer. What only the session kept from being sent twice gets a `GET_LOCK` of its own first.
- A step that goes on with the session after the answer (a page drawn on the same request, a mark kept in the session) calls `pg_session_settle()` and then `pg_session_reopen()`, which answers false when the person signed out meanwhile: what it writes after that is stored nowhere. The whole pattern in one call: `mp_settings_ask()` (marketplace_settings.php), `connections_drawn()` (connections.php).
- `pg_session_release()` turns the session's cookie off for the rest of the request, so the session opens again after the first output too, and a late answer never replaces the cookie of a newer sign-in.

## Why?
- PHP's file session runs one request of a browser at a time (`session-lock-light-requests.md`). With a stand-in service answering after 6 s, a second panel page of the same browser waited 5.5 s on each page below; after, 0.02 s.

## Which pages do it?
- `marketplace_products.php` (`read`, `list_fetch_categories`, `list_form`, `list_category`), `marketplace_settings.php` (every step that asks the marketplace, `delete` with a webhook included), `shipment_label.php` (every POST, a label's document), `search_console.php`, `update_exchange_rates.php`.
- `erp_inbox.php`, `erp_account_sync.php` (`fetch`, `bulk_push`), `erp_account_sync_item.php` (`align`, `refresh`, `push`), `get_erp_edoc_test.php`, `connections.php` (chat test, "Save and try" of an e-document provider, Merchant Center, Paraşüt, Xero, QuickBooks, Claude's try, Check and Disconnect of any account, and the pages of Merchant Center, Xero and QuickBooks, which read the service while they are drawn).
- `edit_supplier_feed.php` (pull, test, first read), `messages_templates.php`, `import_design.php` (the check of the address, the scan, the import), `cloudflare.php` (reads and changes).
- A page drawn by the same request (`cloudflare.php`, a feed's test) calls `pg_session_settle()` and then `pg_session_install_open()` before it draws: `pg_session_view_key()` needs an open session.

## What keeps a double press from sending twice?
- A lock of its own for each: `outside-call-double-press.md`.

## Which ones were not changed?
- `connections.php`: the save of a Cloudflare token and the MCP connectors' pages were not looked at.
- `import_products.php` never did (`list_import_run.php` lets go), nor `edit_product.php` (it only queues).

## What guards it?
- `tests/outside_call_session_test.php` runs a copy of each page with its functions stubbed and a real session file: the lock is free during the call, the notice arrives, a taken lock sends nothing, a sign-out meanwhile stores nothing. `connections.php` and `import_design.php` are checked by the order of their source, and `helpers/session_reopen_run.php` opens a session after output.

Related: docs/memory/platform/outside-call-double-press.md, docs/memory/platform/session-release-file.md, docs/memory/platform/session-lock-light-requests.md, docs/memory/commerce/shipment-label-pickup.md
