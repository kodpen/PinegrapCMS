---
name: feedback-loop-hunt
description: Bug hunt of the satisfaction survey loop (sends, answer page, follow-up, escalation, feedback API, 2026-12-11, #15000): four faults fixed, the stop link's 30 days left as #15007, what read clean
---

## What was fixed?
- Another score clicked in the e-mail after answering, within the 7 days: the page said "Your answer has been saved" and kept the old score. Now `pg_feedback_answer_form_open()` opens the form with that score chosen; Send saves it.
- The reminder looked only at the person (stop, bounce, consent). Now it also takes `pg_feedback_record_verdict()` as the send does: a booking no longer done, a cancelled order, a reopened conversation or a void ticket holds it back.
- An undone check-in (`event_check_in.php`, request `undo`) left the ticket's survey queued; it now calls `pg_feedback_cancel_record('ticket', …)`.
- A WhatsApp survey's reminder while its template could not be sent was claimed and lost; the reminder page now reads `pg_feedback_due_channel_sql()` as the due page does, so it waits.
- Second hunt: a course survey by SMS or WhatsApp was never queued (the course read no number) and its send looked the number up as an address. `pg_feedback_course_member()` now finds the member by the event's user, the row's address or the row's contact; the phone is the contact's.
- Second hunt: two general job ticks side by side both passed the 30-day check for two rows of one person before either was claimed. The sends and reminders of `pg_feedback_job_run()` hold the cron_runs lock `job_feedback_send` (600 s).

## What was left open?
- #15007: the "Don't ask me again" link expires with the answer link after 30 days (`pg_feedback_token_check()`); how long it should hold needs a decision.
- A fully refunded order keeps its status, so the record verdict still says send; only the queued row is cancelled (`pg_return_refund()`). A reminder after a full refund still goes.

## What read clean?
- `feedback.php`: headers, form token on every post, GET writes nothing, the score-only write never overwrites, the stop page's POST.
- Token make and check, stored hash, re-signing at the send, the no-answer and 30-day queued cancels, fatigue across surveys in one pass, the claim of a send and of a reminder.
- `pg_feedback_answered()`, the follow-up claim, owner pick, task input, channel line, escalation query and claim, outcome part.
- `GET /feedback/responses` (filters, cursor, contact rule, hidden fields) and `GET /feedback/summary` (month check, staff group gate, few rows).
- Second hunt, read clean: the answer page's script and score write, the stop page, the choice answers' language mapping, the edit screen's input (kind lock, channels, WhatsApp), the report's fold and month CASE, the contact card's Scores, the follow-up's claim and the escalation, the WhatsApp due channel SQL.
- Left: erasure blanks `person_hash`, so a person who said "Don't ask me again" and was then erased can be asked again; keeping a stop needs a decision.

Related: docs/memory/platform/feedback-loop.md, docs/memory/platform/feedback-answer.md, docs/memory/platform/feedback-send-pass.md
