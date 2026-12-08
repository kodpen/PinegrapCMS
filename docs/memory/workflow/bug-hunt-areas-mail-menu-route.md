---
name: bug-hunt-areas-mail-menu-route
description: Bug hunt of Incoming e-mail pinned to the main menu and of where a new e-mail conversation goes (2026-12-08): one fault fixed, one issue opened, what read clean
---

## Which area and files?
- Pin to main menu on the Incoming e-mail toolbar and row 27 (`ui/main-menu-mail-row.md`): `includes/workspace/mail_menu.php`, the `ws_mail_menu_pin` action, `ws_mail_menu_pinned()` in `frame.php`, the row in `output_menu()`.
- Routing a new conversation (`workspace/mail-routing.md`): `includes/workspace/mail_route.php`, its call in `ws_mail_ingest()` (`mail.php`), the recipients read from `pg_mail_parse()`.
- Tests `tests/mail_menu_pin_test.php`, `tests/workspace_mail_route_test.php`.

## What was fixed?
- The line a known customer's channel gets ("An e-mail from … came into …") took a sender's tag out of its brackets in one pass: a subject or name with `<<@user:5>>` came out as a live `<@user:5>` mention in that channel. `ws_mail_customer_line_text()` now repeats it until nothing changes; test with nested brackets.

## What became an issue?
- #14456: the same one-pass strip in `ws_mail_message_body()` (`mail.php`, every incoming mail's channel message) and `ws_mail_triage_plain()` (`mail_triage.php`); `mail.php` was read-only for this hunt and triage outside it.

## What read clean?
- Pin: the action's gate (`ws_mail_list_visible()`) and the menu's (`pg_messages_mail_visible()`), the insert-or-update on `ws_profiles` (every other column has a default), the badge counted by the same `ws_mail_unread_count()`, the button's label and state.
- Routing: header names are lower case from the parser, so Delivered-To / X-Original-To / Envelope-To are read; recipients lower case and once; `+tag` only on the box's own address; an archived or missing route channel falls back to the box's; customer channels come without archived ones, only `public` / `private`, never the conversation's own, at most three.

## What was left, and why?
- `+billing` and `support+billing@shop.test` on the same box are two routes to the same address and the form takes both: the first in order wins, no wrong delivery.
- The pin action answers while the unread marks' table is missing (an update not run to its end) and the screen adds the row, which the next page leaves out: the tab itself refuses then, so nobody reaches it.
