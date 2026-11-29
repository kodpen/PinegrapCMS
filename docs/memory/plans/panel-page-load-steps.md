---
name: panel-page-load-steps
description: Plan panel-page-load, PL2b: the three places of the panel's frame that still load the whole Workspace module, what moves into frame.php, the callers that then load the module themselves, the tests
---

## Where is the plan?
- `panel-page-load.md`. `FR` is `includes/workspace/frame.php`, "the module" `includes/workspace/bootstrap.php`. PL2c: `panel-page-load-steps-2.md`.

## What still loads the module? (architect, 2026-11-29, development 470132d3)
- `pg_messages_mail_visible()` (`includes/fn/messages_area.php` 161), asked by `output_menu()` (`includes/fn/output.php` 4487): for every person signed in once the mailbox tables are there (`ws_mail_on()`), Workspace on or off, mailbox or none.
- `pg_settings_mail_settings_allowed()` and, with the Workspace on, `pg_settings_workspace_settings_allowed()` (`includes/settings/registry.php` 1522, 1495), asked by the header's Settings button: `pg_settings_modal_button()` (`output.php` 3119), `pg_settings_reader()`.
- Seen with a probe in `bootstrap.php`: `view_orders.php` included 740 files, 248 of the module; 504 in a rough trial where the three loaded the eleven files their functions live in. Of the menu's 154 addresses 4 then load the module with the Workspace off, 19 of 155 with it on, each for its own screen; none failed, and with it on none differed from development but by the time. GET only, no mailbox.
- So PL2's smoke never ran without the module: PL2b's is the first.

## PL2b: what changes?
- The two settings gates require `FR`, not the module: they call `ws_ready()`, `ws_enabled()`, `ws_rights()` (`access.php`) and `ws_mail_ready()`.
- `pg_messages_mail_visible()` requires `FR`. Moved into `FR` word for word, as PL2 did: `ws_mail_list_visible()` (`mail_list.php`); `ws_mail_routes()`, `ws_mail_route_match()`, `WS_MAIL_ROUTES_MAX` (`mail_route.php`); `ws_mail_ready()`, `ws_mail_box_settings()` (`mail_settings.php`); `ws_viewer()` (`refs.php`); `ws_thread()`, `ws_threads_ready()`, `ws_channel_is_thread()`, `ws_thread_parent_channel()` (`threads.php`). Each old home requires `FR`.
- `pg_messages_mail_unread()` requires the module before `ws_mail_unread_count()`: only a person who sees a mailbox gets there, until PL2c.
- Three callers got the module from these gates and now load it, once their gate says yes: `pg_dashboard_v2_card_mail()` (`includes/dashboard/v2/cards/mail.php` 66) before `ws_mail_reads_ready()`; the `mail` case of `includes/dashboard/v2/cards.php` 363, whose `function_exists('ws_mail_reads_ready')` would hide the card; `includes/settings/email.php` 51 before `ws_mail_settings_boxes()`.
- Read, and said in the PR: every caller of `pg_settings_reader()`, `pg_messages_mail_visible()` and `pg_messages_tabs_for_user()`; every `function_exists()` on a moved name outside the module. `pg_ai_write_ws_member()` (`includes/fn/ai_write.php` 1485) takes `ws_viewer` for "the module is loaded".

## PL2b: where does it break, and which test?
- A guard on a moved function standing for the whole module; a constant left in its old home (PL2's `WS_NOTE_MAX`); a function defined twice.
- Red first, in `tests/panel_frame_workspace_test.php`, the process with `functions.php` and `FR` alone: every `ws_` function a function of `FR` calls exists (tokens: a name before `(`, a callback string) and every `WS_` constant it reads; the three gates name no `bootstrap.php` and what they call exists; the three callers above require the module before their first `ws_` function `FR` lacks; every old home requires `FR`.
- By hand, in the PR: the smoke (`workflow/panel-smoke-check.md`) with the Workspace off and on (`UPDATE config SET workspace_enabled = 1`), each address compared with development on one database; then, with a mailbox whose channel the administrator reads, the Communication row and its count, the dashboard's "Incoming e-mail" card, Site Settings › "E-mail" and "Mailboxes", `messages_mail.php`. The files a page includes, before and after.

Related: docs/memory/plans/panel-page-load.md, docs/memory/plans/panel-page-load-steps-2.md
