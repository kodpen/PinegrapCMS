---
name: workspace-flows-assist-deciders-told
description: The "Chosen people" of a flow's assistant box are told that a job waits for them: one bell line a job (inbox kind assist_decide), and the Assistant card and my-day count it
---

## How do the chosen people learn that a job waits for them?
- Architect (2027-01-01): a box that lets a person be chosen by name tells that person. One bell line a job for each of them as the job starts to wait, none for each proposal, no reminder, no e-mail, no setting of its own; and the two lists count it. Before #24029 they were told nowhere but on the job's card, and at the end of the time the proposals closed or were applied unseen (#24011).
- "Everyone who writes in the channel" stays silent, and the person the flow runs for is told nothing new, unless they are chosen too.
- `includes/workspace/assist_deciders_told.php`, loaded by its callers.

## Who gets a line?
- Whoever can decide at that moment: `ws_assist_waits_on()` asks `ws_assist_decider_is()` (named, writes in the report channel), a disabled account is none (`ws_ai_viewers()`), a page's design asks `ws_assist_design_may()` as well.
- `ws_assist_job_settle()` calls `ws_assist_deciders_tell()` on the turn from running to waiting. A trial, and a job that waits with questions alone, tell nobody.
- A job that waits again after an answer keeps the line it has; where the person had decided everything and something new was proposed, the old line goes and a new one is written.

## What does it say?
- "A flow waits for your decision", under it the flow's name, how many proposals wait for this reader and the channel. Never a record or a value, for anybody: the line goes to phones too, and there are not two texts by reader. The flow's name is not in the title, where a long one cut the verb off at 390 px.
- It is drawn from the job as it stands. Settled, it reads as an approval request's (`approval-line-who-decided.md`): "Approved: <flow>" with "Bo approved it.", "Rejected: …", "Decided: …" with both names, "Closed without a decision: …" with "Closed unanswered.", "Applied: …" with "Applied when the decision time ended". Read from the job's log (`ws_assist_decided_by()`).
- With "Everyone approves" a person who gave their own reads "You approved: <flow>", "Still waiting for: …"; held by "Apply none" for the job itself, the words of the card's row (`assist-apply-none-whole-job.md`).
- A proposal that has all its approvals waits for nobody: no line asks for it and no list counts it.
- `ws_assist_deciders_settled()` marks it read for whoever nothing waits for any more: at every settle of the job, a stopped one's too, and after an approval that waits for the others.
- It stands under "Asked of me" (`ui/bell-filters.md`); its button opens the card.

## What do the lists count?
- `ws_assist_asked()`: the jobs waiting, or stopped with proposals left, whose box names the reader, less the ones that run for the reader (read by `requested_by`). One's own approval takes a proposal out of both lists.
- The dashboard's card: a chip a change in the words of the job's card, so of a record the reader may not read only "Change: Update Contact"; a page's design as "Change: Page design".
- `proposed_changes` of my-day: through `ws_api_changes_present()`, hidden as on the card. A page's design is no change of that list, so my-day does not have it.

Tests: `tests/workspace_assist_deciders_told_test.php`, `tests/dashboard_v2_ai_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-deciders.md, docs/memory/ui/dashboard-v2-ai-card.md
