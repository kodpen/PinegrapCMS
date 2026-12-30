---
name: api-connected-accounts-stopped
description: Who is told that a connected account stopped (reauth, connect it again): the operations alert connection_stopped, a person's own bell row, which other warnings stay silent
module: connect_stopped
---

## Who is told that a connected account stopped?
- One of the site's own accounts (`user_id` 0): the operations alert `connection_stopped`, "A connected account has to be connected again" (bell, e-mail, device banner, the chat targets that choose the code; `platform/ops-alerts.md`). Architect (2026-12-24, #19153): once per account.
- A person's own account: a bell row for that person alone (action `connection_stopped`, `target_user_id`, `reference_id` = the account), "Your connected account has to be connected again". No e-mail, and no administrator sees it.
- Both name the provider, the account and the features that wait (`pg_connect_stopped_text()`). Until #19393 only Connections and one Site Log line said it.

## What do they open?
- `pg_connect_stopped_place()`: the site's account its provider's page (Google, Microsoft, GitHub, Xero, QuickBooks, Paraşüt) or drawer on Connections, an MCP server its drawer of Site Settings (`#pgset-ws-mcp-<id>`); a person's own the screen that asked for it (calendar, notes, file picker, Workspace), as Connections is the manager's. A provider that gets a page of its own is added there (a test compares).
- The alert's `notifications.product_id` carries the account id; `pg_ops_alert_code_url()` reads it.

## When, and when again?
- `pg_connect_mark_reauth()` tells only from the call that turned the row to `reauth`; later calls answer from the row. A provider that does not answer, a 5xx or `invalid_client` is no stop (`api-connected-accounts-renewal.md`).
- Connected again or removed: `pg_connect_stopped_clear()` deletes the rows and the alert's send time, so a second stop on the same day is told again.
- A permission found withdrawn only while the account is being disconnected tells nobody (`pg_connect_ending()`).
- An account already in `reauth` before the update is not told; Connections shows it as before.

## Which other warnings could ring for the same cause?
- Remote backups: `backup_remote_failed` is silent only on the day the stop was told (`pg_connect_stopped_told($id, 86400)`); from the next day it rings daily until the account is connected again. The daily one is meant. Architect (2026-12-24): a site without backups must not go quiet. The Site Log line and the error on the Backups card are written every time; any other failure rings as before.
- The site's mail: `mail_failures` does not count the e-mails a stopped account refused (`pg_connect_stopped_mail_sql()`, by the start of the kept error). The bell rows naming e-mails the queue gave up on stay: they say what to send again. The alert's own e-mail leaves through the same account, so then the bell, the banner and the chat targets carry it.
- Accounting sends: held, no send fails, so `accounting_sync_failed` never rang for a stop; the connection's alert is the one.
- Workspace mailboxes: only a red System Status tile, no message; the connection's alert is the one.

## What is left?
- TikTok Shop answers a refused renewal with a number of its own, never `invalid_grant`, so its account never turns to `reauth` and is not told; Connections shows it as "Renewal refused" (`api-connected-accounts-renewal-refused.md`).

Tests: `tests/connect_stopped_test.php`.
Related: docs/memory/api/api-connected-accounts-renewal.md, docs/memory/platform/ops-alerts.md, docs/memory/ui/bell-row-deleted-record.md
