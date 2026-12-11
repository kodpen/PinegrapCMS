---
name: feedback-loop-hunt
description: Bug hunt of the satisfaction survey loop (sends, answer page, follow-up, escalation, feedback API, 2026-12-11, #15000): four faults fixed, the stop link's 30 days left as #15007, what read clean
---

## What was fixed?
- Another score clicked in the e-mail after answering, within the 7 days: the page said "Your answer has been saved" and kept the old score. Now `pg_feedback_answer_form_open()` opens the form with that score chosen; Send saves it.
- The reminder looked only at the person (stop, bounce, consent). Now it also takes `pg_feedback_record_verdict()` as the send does: a booking no longer done, a cancelled order, a reopened conversation or a void ticket holds it back.
- An undone check-in (`event_check_in.php`, request `undo`) left the ticket's survey queued; it now calls `pg_feedback_cancel_record('ticket', …)`.
- A WhatsApp survey's reminder while its template could not be sent was claimed and lost; the reminder page now reads `pg_feedback_due_channel_sql()` as the due page does, so it waits.

## What was left open?
- #15007: the "Don't ask me again" link expires with the answer link after 30 days (`pg_feedback_token_check()`); how long it should hold needs a decision.
- A fully refunded order keeps its status, so the record verdict still says send; only the queued row is cancelled (`pg_return_refund()`). A reminder after a full refund still goes.

## What read clean?
- `feedback.php`: headers, form token on every post, GET writes nothing, the score-only write never overwrites, the stop page's POST.
- Token make and check, stored hash, re-signing at the send, the no-answer and 30-day queued cancels, fatigue across surveys in one pass, the claim of a send and of a reminder.
- `pg_feedback_answered()`, the follow-up claim, owner pick, task input, channel line, escalation query and claim, outcome part.
- `GET /feedback/responses` (filters, cursor, contact rule, hidden fields) and `GET /feedback/summary` (month check, staff group gate, few rows).

Related: docs/memory/platform/feedback-loop.md, docs/memory/platform/feedback-answer.md, docs/memory/platform/feedback-send-pass.md
