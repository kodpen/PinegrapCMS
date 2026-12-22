---
name: settings-pane-session-release
description: Site Settings dialog: settings_pane.php reads (a pane, the search index) let go of the session before building, so api.php calls beside them stop waiting; one-shot values written back (SW1)
module: session_release
---

## Why did the dashboard's requests wait behind the settings dialog?
- `settings_pane.php` held the session to the end of its draw, and every other request of the browser waits in `session_start()` while one holds it (`session-lock-light-requests.md`). Owner's site (`ui/settings-pane-later-parts.md`): the pane 16.9 s, three `api.php` calls beside it 3.0, 9.8 and 16.6 s, each answering as the one before ended.
- The calls a dashboard sends beside the dialog (`user_online_check`, `check_unread_notifications`, `sitemap_check`, `dashboard_cards`) already close the session in their handlers; what held them was the pane read and the `?search=1` read sent right after it.

## What does settings_pane.php do now?
- A GET past the gate (sign-in, role, the category's gate, the stale-page answer) calls `pg_settings_pane_let_go()` before `pg_settings_fragment()` or `pg_settings_search_build()`: `pg_session_release()` writes the session and closes it; `$_SESSION` stays readable in memory.
- The pane read drops the settings form from the stored session at that point (the read ends with `remove_form()` anyway); the search index leaves it, so a tool's notice still waits for the first pane.
- A POST (a save) keeps the session to its end, unchanged.
- The token is made in `init.php` (`initialize_token()`), never late by a pane.

## What happens to what a pane takes out of the session?
- Some panes read a value once and remove it: `pg_connect_flash_take()` / `pg_connect_last_take()` (E-mail, Mailboxes, Maintenance), `pg_mail_settings_send_test()`, `ws_mail_add_pending()`, the Claude key shown once and `ws_mcp_kept` (Assistants and agents), the Reset Widgets flag (`prep.php`).
- With the session closed these changes are in memory only. `pg_settings_pane_respond()` calls `pg_session_settle()` first: it compares the written copy with `$_SESSION` (`pg_session_changed_paths()`, three key levels deep), and only when something changed opens the session again for a moment and copies just those parts in (`pg_session_apply_paths()`), so another request's write meanwhile stays.
- The settings form is written back only when the pane's build threw (`pg_settings_pane_respond(…, 500, true)`): no notice was handed over, so a tool's sentence waits for the next pane, as before SW1 (hunt #17393).
- A pane that starts writing the session needs nothing more; a value that must not be lost to a parallel request is better taken before the let-go.

## What does a request whose session ended get?
- A pane, a later part, the search index or a save with no signed-in user in the session (a sign-out in another tab while the dialog stayed open) answers 401 `{status: error, message: "Your session has expired. Please sign in again.", expired: true}` before `validate_user()`. The dialog shows the sentence and reloads to the sign-in after 3 s; a later part shows it with "Try again".
- Before hunt #17393 it got `validate_user()`'s redirect to the login screen: the dialog read the HTML as a broken answer and said only that the pane could not be loaded or saved.

## What was measured?
- Sandbox (PHP 8.3 built-in server, 4 workers), `ws_mcp_servers` locked 3 s by another connection so the Assistants pane takes 2.8 s, `check_unread_notifications` sent 0.3 s after it: before 2.50 s, after 8-12 ms (alone 7-16 ms). The same with `?search=1`: 2.51 s → 5 ms.
- Checked there: a connect message and a tool's notice shown once by the E-mail pane, the Reset Widgets flag once by Appearance, no settings form left in the stored session.
- Pinned by `tests/settings_pane_session_test.php`. PR #17318.

Related: docs/memory/platform/session-lock-light-requests.md, docs/memory/ui/settings-pane-cost.md, docs/memory/ui/settings-modal-endpoint.md
