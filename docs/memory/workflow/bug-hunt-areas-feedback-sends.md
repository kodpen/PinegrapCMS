---
name: bug-hunt-areas-feedback-sends
description: Bug hunt of the satisfaction survey sends (includes/fn/feedback_sends.php, 2026-12-05, #13692): faults fixed, what was read clean
---

## What was hunted?
- `includes/fn/feedback_sends.php` and `tests/feedback_sends_test.php`: the queue after a touchpoint, the send pass inside the sending hours, the reminder, the periodic NPS. Second hunt near the surveys; the first: `bug-hunt-areas-satisfaction-surveys.md`.

## Which faults were fixed? (#13692)
- The reminder went 3 days later to a person who clicked "Don't ask me again" on the survey: `pg_feedback_stop()` keeps the row sent, and the reminder never read `stopped`.
- The reminder never looked again at the person: a stop said on another of their surveys, an address that bounced or complained (poll 198), or a commercial survey's consent withdrawn since the send.
- Every course survey was cancelled at the send: the row keeps no member id and the send looked the member up by `user_id` 0. Now by the row's address (`platform/feedback-sends.md`).
- The periodic NPS queued nothing in any round after the first when its contacts fit in one page: the unchanged `feedback_periodic` value counted as a lost claim (`platform/feedback-send-pass.md`).

## What was read clean?
- The event map, the filters, the sending hours (the next 09:00 after 20:00), the queued row and its recipient check, the duplicate guard of one person and survey.
- The record verdicts (booking done, ticket void, order cancelled or review request, conversation closed, queue number cleared, the form's wait for its value), the claim before a send, the link signed again at the send, the fatigue read after earlier rows of the same pass, the no-answer and the 30-day queued cancel.

## What was left?
- A reminder of a WhatsApp survey whose template stopped being sendable is claimed and lost; rare, not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/feedback-send-pass.md
