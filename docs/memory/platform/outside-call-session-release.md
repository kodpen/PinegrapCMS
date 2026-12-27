---
name: outside-call-session-release
description: Panel pages that call an outside service let the session go first: the rule for a new one, the pages, the locks that keep a double press from sending twice, what still holds it
module: session_release, shipment_labels
---

## What is the rule for a new panel request?
- A panel request that calls an outside service lets the session go before the call: `pg_session_release()` once the user, the right and the token are checked and every value it needs from the session is read, `pg_session_settle()` before the redirect or the answer. What only the session kept from being sent twice gets a `GET_LOCK` of its own first.

## Why?
- PHP's file session runs one request of a browser at a time (`session-lock-light-requests.md`). With a stand-in service answering after 6 s, a second panel page of the same browser waited 5.5 s on each page below; after, 0.02 s.

## Which pages do it?
- `marketplace_products.php` (`read`, `list_fetch_categories`, `list_form`, `list_category`), `marketplace_settings.php` (`test`, `invoice_link`), `shipment_label.php` (every POST, a label's document), `search_console.php`, `update_exchange_rates.php`.
- `erp_inbox.php`, `erp_account_sync.php` (`fetch`, `bulk_push`), `erp_account_sync_item.php` (`align`, `refresh`, `push`), `get_erp_edoc_test.php`, `connections.php` (chat test, "Save and try" of an e-document provider).
- `edit_supplier_feed.php` (pull, test, first read), `messages_templates.php`, `import_design.php` (the import), `cloudflare.php` (reads and changes).
- A page drawn by the same request (`cloudflare.php`, a feed's test) calls `pg_session_settle()` and then `pg_session_install_open()` before it draws: `pg_session_view_key()` needs an open session.

## What keeps a double press from sending twice?
- Create label: the address's lock, a marketplace label: the package's, "Send" of an account: the account's, a feed's pull: the feed's. They were there.
- Added with this: cancel label (the address's lock), pickup (one a site, the rows read again inside), marketplace invoice link (`mp_invoice_lock_name()`), aligning a card (`erp_edoc_account_align()`), a feed's test and first read (one file a feed), changes at Cloudflare (waits up to 60 s, as a rule is read before it is written).
- A second press is told the first is running. Two reads at once write the same rows; an older run never takes a newer one's stamp (`GREATEST()` in `remote_products.php`, `listings.php`).
- The credentials test reads the account again before it writes the choices, and a rates refresh reads the stored rates again, so a rate is announced once.

## Which ones still hold the session?
- `import_design.php`'s scan: it prints while it reads and stores its list at the end, when no session can be opened again.
- `marketplace_settings.php`: mark invoiced, common label, webhook, returns, questions; `connections.php`: Merchant Center, Paraşüt, Xero and Claude.
- `import_products.php` never did (`list_import_run.php` lets go), nor `edit_product.php` (it only queues).

## What guards it?
- `tests/outside_call_session_test.php` runs a copy of each page with its functions stubbed and a real session file: the lock is free during the call, the notice arrives, a taken lock sends nothing.

Related: docs/memory/platform/session-release-file.md, docs/memory/platform/session-lock-light-requests.md, docs/memory/commerce/shipment-label-pickup.md
