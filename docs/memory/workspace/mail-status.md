---
name: mail-status
description: State of a Workspace e-mail conversation (G5a, G5b, mail_status.php): open/waiting/closed, the holder, the first-response target, the card's controls, the automatic answer
---

## Which states, and who changes them?
- Only a support box shows them, its target and its automatic answer (`mail-support-box.md`, WM14).
- `ws_mail_conversations.status`: `open` (new mail, or the customer wrote again: `ws_mail_ingest()`), `waiting` (set when an e-mail answer is written, `ws_mail_send_answer()` or the API's `ws_mail_reply_send()`, which also clear `closed_at`), `closed` (by hand; `closed_at` set, cleared when opened). Words `ws_mail_statuses()`.
- Holder `assignee_id`: assign `me`, `none` or a person's id (one's own id is `me`). Somebody else must be a member who may answer in the channel (`ws_change_viewer_for_id()` + `ws_mail_can_answer()`), else error `assignee`; a disabled account: `mail-holder-disabled.md`. Who is told: `mail-notices-and-event.md`.
- Action `ws_mail_conversation` (`actions.php`) → `ws_mail_conversation_set()`: whoever may answer in the conversation's channel (`ws_mail_can_answer()`); `ws_mail_conversation_changes()` is the pure part (columns to write; `nothing` when nothing changes). The card is touched so every reader redraws it.

## What is the first-response target?
- Per box, `settings.first_reply_hours` (0 none, at most `WS_MAIL_FIRST_REPLY_MAX` 720), box form field "First answer within (hours)", `ws_mail_first_reply_input()`; read by `ws_mail_first_reply_hours()`. The resolve-by time beside it: `mail-resolve-by.md`.
- Due = `first_in_at` + target while `first_reply_at` = 0 and not closed (`ws_mail_first_reply_due()`); a "waiting" set by hand without an answer still counts; the automatic answer is no answer. The card shows "First answer by …" or a red "First answer overdue" (`ws_mail_first_reply_html()`); `ws_mail_items_map()` reads each box's target once per page.

## What does the card show?
- `ws_mail_card_html()` on the conversation's card: the status badge and the holder's name (`ws_mail_status_html()`), for every reader.
- Payload `mail_state` (`ws_mail_state_offer()`: status, mine, taken, assignee, me) only where `mail_reply` is offered; `workspace_mail.js` draws a status select and a holder select (Nobody, Me, the open channel's `members`; a holder outside them reads "Somebody else") beside "Reply by e-mail". The take/let-go button went with G5b. Texts `ws_mail_status_js_strings()` (in `screen.php`'s config).

## When does a box answer by itself?
- Columns `auto_reply` (0 by default) and `auto_reply_text` (owner answer 8). Box form "Automatic answer": switch and text; on needs a text, at most `WS_MAIL_AUTO_REPLY_MAX` (5,000) characters (`ws_mail_auto_reply_input()`).
- `ws_mail_auto_reply($box, $item_id)` from `ws_mail_ingest()` only when the mail opened a new conversation and `ws_mail_auto_reply_allowed($parsed)` (pure, RFC 3834, also for the away text): never a list, another automatic answer, a null Return-Path or a no-reply sender; the mail still comes in.
- `ws_mail_auto_reply_due()`: on with a text, the mail's `auth` is not `fail` (an answer to a forged address reaches a stranger), and no automatic answer to that address from this box in `WS_MAIL_AUTO_REPLY_EVERY` (a day) (`ws_mail_auto_reply_sql()`: no Sent-folder copy).
- Sent by `ws_mail_auto_reply_send()`, shared with a holder's away text (`mail-away.md`): through the box's route (`ws_mail_reply_route()`; none: nothing sent), queued, threading headers and the `[#T<id>]` subject like an answer, `'auto_submitted' => true`: `email()` adds `Auto-Submitted: auto-replied` (RFC 3834), and our own loop gate refuses such mail too.
- Kept as an `out` item with `user_id = 0` (`ws_mail_item_is_auto_reply()`; a person's answer always has a writer), drawn under the card with badge "Automatic answer" and the box's name. It is not the first answer (`first_reply_at` untouched) and leaves the status open.

## Tests?
- `tests/workspace_mail_status_test.php`. Writes, sends and the browser controls not run (PR #2923).
