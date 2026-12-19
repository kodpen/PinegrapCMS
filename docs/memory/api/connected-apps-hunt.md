---
name: connected-apps-hunt
description: Bug hunt of the Connected applications screen (connected_apps.php, 2026-12-19): the turned-off card, End all connections and unexchanged codes, what read clean
---

## What was fixed?
- With OAuth switched off for the whole site (no active `oauth` row on Application Access), every card said "Nothing any more: the permissions it was given were taken away." and showed no "Turned off by the site" pill. Now `pg_oauth_connection_turned_off($app, $connection)` (true with no OAuth app, a client turned off or a client row gone) drives the pill, and an empty "It may:" reads "Nothing while the site keeps it turned off." Test: `tests/oauth_connected_apps_test.php`.
- "End all connections" ended the rows but left the person's unexchanged authorization codes: an application that had just passed the consent screen could still trade its code (60 s) for a new connection afterwards. It now calls `pg_oauth_codes_forget_user()` first, as a password change or "sign out everywhere" does (`api_devices_revoke_user()`).

## What did the hunt read clean?
- Owner check: `pg_oauth_connection_end()` matches the row by id, `user_id` and `oauth_client_id > 0` in one query; another person's id ends nothing.
- CSRF: `validate_token_field()` on every POST; the form carries `get_token_field()`. Each button asks before it posts.
- Escaping: names, identity host, resource path and scope lines go through `h()`; the notice's name is escaped before `add_notice()`.
- What ending revokes: `api_device_revoke()` deletes the `api_devices` row, which holds the access and the refresh token (and the previous refresh token's grace), and its rate rows.
- Dates: "Connected on" is `created_timestamp`; "Last used" is set at creation, on each refresh and at most once a minute on use, so it never reads "Never" for an OAuth row.
- No-store: `connected_apps.php` is in `pg_panel_no_store_screens()` (`private, no-store`).
- A client turned off keeps listing what it may do once switched back on, beside the pill: its connections are kept and given back (`api-oauth-server.md`).

## What was left?
- A single "End connection" does not drop that client's waiting codes: a code there is a connection the person has just agreed to again.
