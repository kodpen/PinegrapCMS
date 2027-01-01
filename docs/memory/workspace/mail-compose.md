---
name: mail-compose
description: New e-mail in the Workspace (WM5, #8719): the form and its fields, where it opens, the panel actions, who may send, the unsent form kept in the browser, a mailbox's Signature and where it goes
---

## Where does New e-mail open?
- The E-mails screen's toolbar (primary slot, `data-ws-mail-new`, drawn only when `ws_mail_send_boxes()` gives a box) and the channel menu of a channel a mailbox keeps its mail in (`mail_new` of `ws_channel_detail()`, `ws_mail_compose_in_channel()`). Both open one drawer, `id="ws-mail-compose"` (`PGWsMail.compose()` in `assets/js/workspace_mail.js`); `ws-mail-new` is the settings card's New mailbox collapse.
- From a channel the form starts on the first box keeping mail there and on that channel. After a send the screen opens the new conversation in the pane; the channel syncs and shows the card.

## Which fields, in which order?
- From (a box, "name <address>"), Kept in (that box's channels: its own first, "The mailbox itself" for a box kept in no channel (`mail-room.md`), then its routes' channels the person may post in), To, "Cc and Bcc" (a link that opens both; open at once when a kept form has them), Subject, Text (50,000; formatted since MA10b2, [[mail-html-written]]), the Signature preview under the text, Files (several, removable before sending).
- Addresses are separated by commas; every check is the server's (`ws_mail_send_input()`).

## Which actions, and who may send?
- `ws_mail_compose`: the boxes (`ws_mail_compose_boxes()`: id, name, address, signature, channels id and name; never the route or settings) and the writer's name. `ws_mail_new`: the form as `multipart/form-data` with `files[]` (`ws_mail_compose_files()`, each through `ws_upload_part_error()`), turned into `ws_mail_send()`'s array by `ws_mail_compose_mail()`.
- Both refuse a guest ("You cannot send from this mailbox.") and answer "The database has not been upgraded yet." before 11.0.185. What another refused mailbox says: `mail-api-mailboxes.md`. Everything else is `ws_mail_send_check()`: the box from `ws_mail_send_boxes()`, the channel one of its channels (`ws_mail_can_answer()`), addresses, subject, text, files, the bounce list, the hourly limit (`mail-send.md`).
- People only: the API route and tool (`mail-api.md`) take the same fields, HTML and files by Files id (`mail-api-html-files.md`), under `workspace:mail_send`; assistants never send (`mail-decisions.md`).
- Every `ws_mail_*` case is a row of `pg_panel_actions()` (`includes/panel/actions.php`), checked by the test below. Before #8719 none was, so `api.php` answered "Invalid action." to Reply by e-mail, Send again, the status controls, the pane, Load more and Mark all as read.

## Where is the unsent form kept?
- `localStorage` `ws-mail-new:<api url>|<viewer>`: one form per site and person (not per channel), `{ box, channel, to, cc, bcc, subject, text, at }`, saved 400 ms after typing pauses, dropped when the form is emptied, on Send and by Discard on the "Your unsent e-mail was brought back." line. Older than 14 days or without words it is not restored and is removed. Files are never kept. Every storage call is in `try`/`catch`. The composer's own slots: `workspace-unsent-draft.md`.

## What is a mailbox's Signature?
- Box form field "Signature" (Workspace settings, Mailboxes): plain text in `settings.signature`, no schema; `ws_mail_signature_input()` keeps line breaks, drops other control characters, a typed leading "-- " line and empty lines at the ends; at most 1,000 characters (`WS_MAIL_SIGNATURE_MAX`) and 12 lines (`WS_MAIL_SIGNATURE_LINES`), checked even for a box without servers.
- A new mail's text (`ws_mail_send_body()`, built by `ws_mail_send_properties()` when it leaves): the text, "-- ", the writer's name or own signature (`mail-own-signature.md`), then the Signature, else the box's name. The form shows the same lines.
- Answers take it too (WM7): `ws_mail_answer_body()` for the panel's and the API's answer, the quote under it (`mail-reply.md`).

## Tests?
- `tests/workspace_mail_compose_test.php` (pure parts, Node, wiring); never run against a mail server.
