---
name: assist-apply-none-whole-job
description: "Apply none" of a flow's assistant box holds approved changes for an open question and a request at work; a refusal closes what a later answer brings; whose that proposal is
---

## What does "Apply none" wait for?
- Architect (2027-01-01): it counts for the whole job. Approved changes wait until no question is open and no request of the job is at work, then they are written without another press; once one was refused, a later answer's proposal cannot be applied either.
- Symptom it fixed (#24084, PR #24106): two changes approved while the assistant worked on an answer were written at once; the third one the answer brought could still be refused.
- "Go on with the approved" waits for neither. A change an area at "Applies" writes at once is no proposal: it is neither held nor set aside.

## Where is it?
- `includes/workspace/assist_deciders_hold.php`, loaded by its callers. `ws_assist_decide_in_hand()`: `request` (the job is `running`, a list between two records too, or a request is open), `question` (an item at `question`), else ''.
- `ws_assist_decide_release()` from `ws_assist_job_settle()`, each time the job waits: everything approved and nothing in hand, so `ws_assist_decide_apply()` writes all, `decided_by` whoever gave the last approval. So an answer, "Leave it", a request that failed, was stopped or ran out of time all write what was held.
- What could not be written then stays pending and is tried again by the hourly look, not at once (`ws_assist_decide_written()`).
- `ws_assist_decide_refused_aside()` in the same settling: a `declined` line in the log sets aside every proposal that came after it, in the name of who refused.

## What does the card say while it waits?
- "Approved, waits for the job's open question" or "Approved, waits for the assistant to finish" on the row and in the bell; Approve is gone for everybody, Dismiss stays. Approve all says "2 approved, waiting for the job's open question.".
- The foot names no person for such a row, nor for one everybody approved that waits for the other proposals (until #24184 it counted that one under "1 of them wait for another person."), and neither the bell nor the two lists ask anybody for it.

## What if the time ends meanwhile?
- "When the time ends" decides as ever, over the approved ones too: Close closes them, Apply writes what its area applies. Nothing held is written past the time; a request still at work then is waited for first.

## Why is it written only once?
- The press logs its approval, then asks what the job has in hand; the job waits first, then its log is read. `ws_assist_answer()` sets the job `running` before it takes the question. Turned around, two at the same moment both leave it. Each change is still taken by one conditional UPDATE.
- Tried (sandbox, 2027-01-01): two people and the answer at the same moment, 36 times: written once or set aside whole.

## Whose is a proposal that an answer brings?
- The person's the flow runs for, whoever answered (`ws_assist_followup_owned()` in `ws_changes_store()`). Before #24106 it was the answerer's, and where another decider had answered no approval was accepted: "Only the person who asked Pinegrap AI can apply this change.". A chain stays with who asked for it.

Tests: `tests/workspace_assist_deciders_hold_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-deciders.md, docs/memory/workspace/assist-stopped-job-closes.md
