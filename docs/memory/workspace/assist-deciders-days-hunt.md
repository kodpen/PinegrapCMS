---
name: assist-deciders-days-hunt
description: Bug hunt of a flow's assistant job that waits for days while its deciders change: what each change does to the card, the bell line and the decision; fixed, tried, left
---

## What was fixed? (#24080)
- Approvals were lost from a job's log: past 500 lines the oldest line went, so with 120 proposals and five people who all approve, 100 stayed waiting though everybody had said yes, and their lines in the bell were read. Approvals and refusals are neither counted nor dropped now (`ws_assist_log_decides()`), and a shortened log is written only over the text it was read from.
- A yes to a proposal closed or refused a moment before answered "waiting for the other deciders"; now "Somebody has already decided about this proposal.".
- The person the flow runs for was disabled, left the channel or lost the right to the record: the card offered Approve, and the press told the approver "You cannot post in that channel." Now the row says what stands in the way, offers only Dismiss, and the refusal names the person the flow runs for. Its foot no longer counts such a row, or one whose record is gone, as waiting for another person.
- "When the time ends: Apply" said "Applied" in the bell and the job's record also where every record had changed meanwhile and nothing was written.
- A change its record refused named the person the flow runs for as `decided_by`, not who approved it.
- "One of them is enough": the card still waited by name for a chosen person who was disabled or had left the channel.

## What was tried and is right? (sandbox, by the product's functions, confirmed 1, 2027-01-01)
- "Everyone approves", one disabled or deleted after approving: the approval counts. Before approving: it closes when the time ends.
- Two last approvals at once, four times: written once, one decision message. The hourly look beside a press, four times: written or closed, never both.
- An answer that brings a proposal after everybody approved: each chosen person has one line, unread again.
- Archived channel: nobody decides, the time's end closes the job even where it is set to Apply.
- The job keeps the box it started with: other people chosen or the box removed later changes nothing of it.

## What was only read?
- A leave is no matter here: who is on leave stays a decider, and the end of the time closes the job.
- A paused flow's open run goes on; a cancelled run and a deleted flow stop the job (`workspace-flows-assist-stop.md`).

## What was left?
- "Apply none" and proposals made after the first ones were written (#24084), and the proposals of a cancelled run without an end (#24085): decided and fixed in #24106, `assist-apply-none-whole-job.md`, `assist-stopped-job-closes.md`.
- In an archived channel the line in the bell stays unread until the time ends.

Tests: `tests/workspace_assist_deciders_days_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-deciders.md, docs/memory/workspace/workspace-flows-assist-deciders-told.md, docs/memory/workspace/approval-disabled-person.md
