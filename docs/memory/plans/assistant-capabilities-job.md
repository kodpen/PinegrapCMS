---
name: assistant-capabilities-job
description: Plan assistant-capabilities, step AC1 in detail: the leave for one job in a talk, the card that asks, what each choice does, which changes always ask, the leave taken back
priority: 6
---

## What is a job, and when is leave asked?
- Sheet 1, board D, and `studio.html` S2 (`assistant-talk-drawing.md`). Owner (2026-12-14, poll message 2290, `workflow/decisions-made-product-234.md`): leave for one job, and what cannot be undone asks every time.
- A job is one request of the talk and the requests started by a button of its own answer: "Go on", which ends an answer that says more steps follow, or an option of its question. Every line the person writes is a new job (architect 2026-12-16: the talk's requests have no other bond, and a leave is kept narrow).
- When a job's answer proposes more than one change, or says more steps follow, a leave card stands above its first proposal: the question "May the assistant apply this job's steps without asking?", the sentence "Steps that cannot be undone are still asked one by one.", and the buttons "For this job" (filled), "This time" (quiet), "No" (ghost).
- It is the Console's permission card with other words (`designer/designer-console-assistant.md`): the same markup, the same waiting on the request.

## What does each choice do?
- "For this job": every change of the job that may be applied at once is applied as it comes, in the asker's name, through `ws_change_apply()` with every check of the approval route, as a flow job's "Applies" level does (`workspace/workspace-flows-assist-applies.md`). Its card reads "Applied · 15:24" with "Undo".
- "This time": the change under the card is applied, the next asks again.
- "No": every change stays a proposal with Apply, Compare and Dismiss, as today.
- After "For this job" a quiet line stands under the card: "Leave given for this job · Take it back". Taking it back stops the at-once applying from the next change on; what was applied stays, each with its own Undo.
- The leave ends with the job. It is never kept for the talk, the day or the person.

## What always asks?
- A change `ws_change_tier()` puts in tier 3 (a deletion, an invoice, a money field, an order's status or cancellation), and every action that sends something outside the site (a mail, a message to a customer, a post) or moves money (a payment, a refund). Its card keeps Apply, Compare and Dismiss whatever the leave, with the line "This cannot be undone, so it is asked."
- A change the asker could not make themselves is refused as today; a leave widens nothing.
- The Studio's design proposals and its Console keep their own cards and permission; a leave given in a talk does not reach them.

## Where is the leave kept?
- In the first request's file `data/assistant_talk/request-<id>.json` (architect 2026-12-16; `ai_state` is emptied by `ws_ai_deliver()`): who gave it, when, whether it was taken back, and the requests that go on from it. No table or column.
- Written only by the button's action. A file missing, unreadable or of another person's request is no leave.
- A change applied under it has `applied_by_kind = 'assist'`, the value a flow job's change has, with no job beside it; its Undo is `ws_agent_change_undo()`'s. The step first reads every place that reads that value and names in its PR any that needs a job.

## What must not be skipped?
- Search first: `ws_change_apply()`, `ws_change_tier()`, `ws_assist_apply_at_once()`, `ws_agent_change_undo()` and `ws_agent_undo_kinds()`; the talk's applying calls them and adds no road of its own.
- A test classes every action of the change catalogue as "may be applied under a leave" or "always asks"; an action not classed fails it, so a new kind cannot slip through.
- A leave is given only by the talk's person, by the button: never by a line's words, an assistant's text or a tool's answer.
- `tests/assistant_job_leave_test.php`: each choice; tier 3 and each sending action still asked; taken back; ended with the job; another person's request never under it.
- `workspace/assistant-job-leave.md` is written; `workflow/decisions-made-product-201.md` is not changed (part 234 says how it is widened).

## Screen check?
- Light and dark at 1440 and 390 px, in the panel and in the Studio tab: the leave card; a job applying three changes with the quiet line; a tier 3 change asking in the middle of it; the leave taken back; "No".
