---
name: mail-answer-left
description: When a Workspace e-mail answer counts as an answer (#19034): a cancelled or failed one gives back "waiting" and "Answered", a Send later one counts from when it leaves; the functions
---

## What does writing an answer set?
- `ws_mail_send_answer()` sets the conversation `waiting`, `last_out_at` and, once, `first_reply_at` when the answer is written (`mail-reply.md`).

## And when it does not leave?
- Cancel sending, and the queue's `failed` or `suppressed`, call `ws_mail_answer_not_left()`: `last_out_at` and `first_reply_at` become those of the other answers (0 for none), and `waiting` is `open` again when the customer wrote last. A closed conversation stays closed.
- Symptom fixed: a cancelled answer left "Waiting for the customer" and "Answered · who · time" on a conversation whose customer had got nothing; it stood in nobody's Incoming list (Open) and was never overdue.
- Another mail that did not leave, a draft, an automatic answer and the mail that opened the conversation are no answers (`ws_mail_first_other_answer()`).
- Undo and a held mail go the same way (`ws_mail_undo_conversation()`). Before, a colleague's answer written meanwhile was forgotten as the first one, and the conversation read "First answer overdue".

## And when it leaves later than it was written?
- Send now, the job at the Send later time, Send again, and an old queue row that left after all call `ws_mail_answer_leaves()`: `first_reply_at` (unless a colleague answered before) and `last_out_at` are the moment it goes.
- When the customer wrote after it was written, their mail stays the last word: status `open` and `last_out_at` are left, so the conversation stays to be answered.
- The pane draws such an answer under the mails that came before it left (`ws_mail_pane_order()`); one still waiting stands where it was written.

## What is not covered?
- WhatsApp and SMS answers (`mail_phone.php`) have their own outcome and keep what they set. The API's plain reply sends at once and writes only after the mail left.
- While an answer waits for its time the conversation reads "waiting" and "Answered", beside the badge "Sends at …". That is the team's screen; the customer reads "Open" (`support-requests-hunt.md`).

Tests: `tests/workspace_mail_three_colleagues_test.php`, `tests/workspace_mail_undo_test.php`.

Related: docs/memory/workspace/mail-send-later.md, docs/memory/workspace/mail-undo-send.md, docs/memory/workspace/mail-card-answered.md
