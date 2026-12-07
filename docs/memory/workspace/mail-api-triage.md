---
name: mail-api-triage
description: Mail over the API since GO1 (#14206): priority, source, resolve-by and remind_at on the conversation, the priority change and filter, Remind me later, remind_days, "I am away"
---

## What does WorkspaceMailConversation carry now?
- `priority` (1 Low, 2 Normal, 3 High, 4 Urgent; an unknown value reads as Normal), `source` (mail, whatsapp, sms, form, chat, account) and `source_id` (the `forms` or `chat_conversations` row, only for form and chat). All three are null while step 11.0.288 has not run: `ws_api_mail_conversation_present()` asks whether the row has the `priority` key, so it stays pure.
- `resolve_by_at` and `resolve_overdue` from `ws_mail_resolve_due()` / `_overdue()` with the box's `ws_mail_resolve_hours()` (read once a request, `ws_api_mail_box_resolve_hours()`); null for a plain box, no target or a closed conversation.
- `remind_at`: the owner's waiting Remind me later time (`ws_api_mail_remind_map()`, kind `later`, `woken_at` 0), null otherwise. The list hides such a conversation without `q`, as the screen does, so it shows in a search.
- `first_reply_due_at` already followed the priority's own hours (`mail-priority-source.md`).

## How is the priority changed and filtered?
- `priority` 1..4 on `POST /workspace/mail/conversations/{id}` goes into `ws_api_mail_conversation_changes()` and the panel's `ws_mail_conversation_check()`; error `priority` is 422 on `priority`. Sent before the step ran: 503 (the check would drop it silently).
- `priority` on the list goes through `ws_mail_list_filters()`; 0 (every priority) before the step. The API passes no plain box ids, so a plain box's conversations are not cut out of the filter as on the screen.

## How does Remind me later work over the API?
- `POST …/{id}/remind` (`when` hour | morning | week | at, `at` ISO-8601), `DELETE …/{id}/remind` and its twin `POST …/{id}/remind/delete` (`'mcp' => false`); handler `ws_api_mail_remind_apply()`.
- `ws_api_person_only()` like the read mark: a device session or an OAuth connection, a key 403. Set and cancel are tools.
- The pane's check was split: `ws_mail_remind_check()` (pane reach, time in a given zone) and `ws_mail_remind_write()`; `ws_mail_remind_set()` runs both. The API's zone is `ws_mail_away_timezone()` (user's, else the site's), since `USER_TIMEZONE` is a panel constant.
- An `at` moment is written back as the form's typed time in that zone (`ws_mail_remind_local()`, seconds dropped), so Send later's limits (5 minutes to 60 days) refuse it with 422 on `at`; a channel no longer read is 404.

## What is remind_days?
- On `…/reply` and `POST /workspace/mail/messages`: Remind me if no answer comes, 0, 1, 3 or 7 (`ws_api_mail_remind_days()`, anything else 422 before the send). After the stored mail `ws_api_mail_no_answer()` calls `ws_mail_no_answer_set()` for the owner, on every path (plain, queued with HTML or files, WhatsApp, new mail).

## How is "I am away" read and set?
- `GET /workspace/mail/away` (`workspace:read`, a tool): `WorkspaceMailAway` {start, end, text, stand_in_id, away_today} from `ws_mail_away_offer()`, all null with none or a range over.
- `POST /workspace/mail/away`: `ws_api_own_words_only()` and `'mcp' => false`, as quiet hours, since the text is later sent in the person's name. The whole range is replaced; no `start` clears it (and its "Away" plan). The drawer's save was split into `ws_mail_away_save_check()` and `ws_mail_away_write()`; 422 on start, end, text or stand_in_id.

## Tests?
- `tests/workspace_api_mail_test.php` (routes, tools, order gate → check → dry run → write, the presenter's new fields, remind_days, refusals, away answer), `tests/workspace_mail_remind_test.php` (`ws_mail_remind_local`). No route ran against a database.

Related: docs/memory/workspace/mail-api.md, docs/memory/workspace/mail-remind-later.md, docs/memory/workspace/mail-away.md
