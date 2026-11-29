---
name: frame-file
description: includes/workspace/frame.php, what the panel frame loads instead of the whole Workspace module: who loads it, what lives there, callers that load the module (PL2, PL2b, PL2c)
---

## What is `frame.php`?
- `includes/workspace/frame.php` holds the Workspace functions the panel's frame calls on every page, with `access.php` its only require. The whole module (`bootstrap.php`, about 250 files) loads it too, and every file a function came from requires it, so a caller that loads any of them finds them all.

## Who loads it instead of `bootstrap.php`?
- `output_header()` and `output_menu()` (`includes/fn/output.php`), since PL2 (#12412).
- Since PL2b: the Settings button's two gates, `pg_settings_workspace_settings_allowed()` and `pg_settings_mail_settings_allowed()` (`includes/settings/registry.php`), and the Communication row's mail check `pg_messages_mail_visible()` (`includes/fn/messages_area.php`).
- Before PL2b these three loaded the whole module on every panel page of every site, Workspace on or off, so PL2 made no page faster.
- Since PL2c: the Communication row's unread count `pg_messages_mail_unread()` and the `mail` case of the dashboard's card gate (`pg_dashboard_v2_gate()`, `includes/dashboard/v2/cards.php`). What moved and what it saved: `frame-file-unread-count.md`.

## What moved there in PL2b?
- `ws_mail_list_visible()` (from `mail_list.php`); `ws_mail_route_match()`, `ws_mail_routes()`, `WS_MAIL_ROUTES_MAX` (`mail_route.php`); `ws_mail_ready()`, `ws_mail_box_settings()` (`mail_settings.php`); `ws_viewer()` (`refs.php`); `ws_threads_ready()`, `ws_channel_is_thread()`, `ws_thread()`, `ws_thread_parent_channel()` (`threads.php`). Word for word; each old home requires `frame.php`.
- The thread functions came because `ws_can_read_channel()` (`access.php`) asks `function_exists('ws_thread_parent_channel')`: without them a discussion would read as unreadable, silently.

## Which callers load the module themselves?
- A caller that used a module function only because a gate had loaded the module now loads it after the gate says yes: `pg_dashboard_v2_card_mail()` (`includes/dashboard/v2/cards/mail.php`) before its list; Site Settings › E-mail (`includes/settings/email.php`) before `ws_mail_box_state()` / `ws_mail_settings_boxes()`.
- `pg_ai_write_ws_member()` (`includes/fn/ai_write.php`) took `function_exists('ws_viewer')` for "the module is loaded"; it asks `ws_ai_http` now, as `pg_ai_boot()` does.

## How is a function moved into `frame.php`?
- Move it word for word with its constants (PL2's `WS_NOTE_MAX` fault: a constant left behind). Move what it calls, and what a `function_exists('ws_…')` guard in `frame.php` or `access.php` names.
- Search `function_exists('<name>')` outside `includes/workspace/`: a guard on a moved name that stood for "the module is loaded" answers yes too early.
- `tests/panel_frame_workspace_test.php` reads a `ws_` name as a call only when the module defines that function (`INSERT INTO ws_mail_reads (` is a table). It loads `functions.php` and `frame.php` alone in a separate process: every `ws_` call or callback string of `frame.php` and `access.php` exists, every `WS_` constant is defined, the gates name no `bootstrap.php`, the callers above require the module before their first function `frame.php` lacks.
