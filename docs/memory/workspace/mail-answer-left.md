---
name: mail-answer-left
description: When a Workspace e-mail, WhatsApp or SMS counts as an answer: a cancelled or refused one gives back "waiting" and "Answered", a Send later one counts when it leaves; an unknown outcome
---

## What does writing an answer set?
- `ws_mail_send_answer()` and `ws_mail_phone_reply_send()` set the conversation `waiting`, `last_out_at` and, once, `first_reply_at` when the answer is written (`mail-reply.md`). A new mail (`ws_mail_send()`) sets the first two.

## And when it does not leave?
- Cancel sending calls `ws_mail_answer_not_left()`, and so does every queue's refusal (`ws_mail_answer_outcome()`: e-mail, WhatsApp, SMS): `last_out_at` and `first_reply_at` become those of the other answers (0 for none), and `waiting` is `open` again when the customer wrote last or nothing else left. A closed conversation stays closed.
- Symptom fixed: a cancelled answer left "Waiting for the customer" and "Answered · who · time" on a conversation whose customer had got nothing; it stood in nobody's Incoming list (Open) and was never overdue.
- The mail that opened the conversation gives back what it set in the same way. It is never a first answer (`ws_mail_first_other_answer()`), nor is another mail that did not leave, a draft or an automatic answer.
- Conversations from before this rule are not rewritten: the card and the assistant's `answered` read what left (`ws_mail_card_answer_left()` over `ws_mail_answer_outs()`), so they say it right for those too; the list's order and the API's `last_out_at` keep the old time until Send again.
- Undo and a held mail go the same way (`ws_mail_undo_conversation()`). Before, a colleague's answer written meanwhile was forgotten as the first one, and the conversation read "First answer overdue".

## And when nobody knows whether it left?
- A WhatsApp or SMS queue's `uncertain` is no refusal: the item reads Not sent, and its `sent_at` keeps when it may have left (`pg_whatsapp_reply_outcome_change()`). `ws_mail_refused()` and `ws_mail_refused_sql()` are the one test: `failed` with `sent_at` 0. The API gives `sent_at` null for both.
- Send again sets that `sent_at` to 0 (`ws_mail_phone_resend()`): a second try refused for certain is a refusal. An e-mail that failed never has a `sent_at`.

## Where does a conversation with neither time stand?
- By `created_at`: `ws_mail_last_at()` and `ws_mail_last_at_sql()` (`frame.php`) are the one order of the list, its cursor, the API and the assistant. With `GREATEST(last_in_at, last_out_at)` alone it would be last, dated 1970.

## And when it leaves later than it was written?
- Send now, the job at the Send later time, Send again, and an old queue row that left after all call `ws_mail_answer_leaves()`: `first_reply_at` (unless a colleague answered before) and `last_out_at` are the moment it goes.
- When the customer wrote after it was written, their mail stays the last word: status `open` and `last_out_at` are left, so the conversation stays to be answered.
- The pane draws such an answer under the mails that came before it left (`ws_mail_pane_order()`); one still waiting stands where it was written.

## What is not covered?
- A mail that left and came back (a bounce) left: it keeps what it set. The API's plain reply and the form's Reply card write only after the mail left.
- While an answer waits for its time the conversation reads "waiting" and "Answered", beside the badge "Sends at …". That is the team's screen; the customer reads "Open" (`support-requests-hunt.md`).

Tests: `tests/workspace_mail_not_left_test.php`, `tests/workspace_mail_three_colleagues_test.php`, `tests/workspace_mail_undo_test.php`.

Related: docs/memory/workspace/mail-send-later.md, docs/memory/workspace/mail-undo-send.md, docs/memory/workspace/mail-card-answered.md
