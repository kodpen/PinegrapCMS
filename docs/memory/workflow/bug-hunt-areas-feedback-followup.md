---
name: bug-hunt-areas-feedback-followup
description: Bug hunt of what follows a survey answer (includes/fn/feedback_followup.php, 2026-12-06): faults fixed, what was read clean, what was left
module: feedback_followup
---

## What was hunted?
- `includes/fn/feedback_followup.php` and `tests/feedback_followup_test.php`: `feedback.received`, the low score's follow-up task, its owner and text, the channel line, `feedback.detractor`, the 48-hour escalation, the drawer part and the outcome. Fourth hunt near the surveys; the others: `bug-hunt-areas-satisfaction-surveys.md`, `bug-hunt-areas-feedback-sends.md`, `bug-hunt-areas-feedback-report.md`.

## Which faults were fixed? (hunt PR, see the PR number in git log)
- A low score of a booking whose staff user (or a form's Form Editor, a conversation's assignee) was disabled or deleted went to that account: no task anybody reads, though the survey had a fallback user. A deleted or disabled user now counts as none (`pg_feedback_followup_owner_pick()`, `platform/feedback-followup.md`).
- The escalation added a deleted or disabled escalation user to the task and claimed the answer, so nobody was told and the follow-up was never escalated again. Such answers now wait until the survey names an enabled user (`pg_feedback_escalation_query()`).

## What was read clean?
- The received payload (first flag, null contact, NPS 0, UTC time), the detractor payload, the transition guard and the owner claim by a conditional UPDATE.
- The task input: tags of the contact and the booking, form, order or ticket event, due in two days, the comment quoted with `<` `>` turned; the channel dropped when the owner cannot post there.
- The channel line (no comment; a `system` message never draws the task card, and `<#task:…>` resolves by the reader's rights), the archived channel check.
- The escalation's open statuses (the five task statuses), its window and limit, the claim before the add; the drawer part found only by the task id and its tags; the outcome values and the edit right of `ws_task_status`.

## What was left?
- A record's user who exists but is no Workspace member is still the owner, so no task opens; whether the fallback user should take it is a product call, not changed.
- With no owner, a low, high, then low answer writes the channel line and `feedback.detractor` again (accepted in `platform/feedback-followup.md`).
- The task keeps the text of the first low write: a comment sent after the score is only in the drawer part and the next `feedback.received`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/feedback-followup.md
