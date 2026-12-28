---
name: workspace-flows-assist-bulk
description: One change over many records by a flow's assistant job (propose_bulk_change): each record asked at the gate and counted in the most changes, always a person's yes, card and drawer
---

## What can a flow's assistant job do with many records?
- `propose_bulk_change`, the windows' own tool (`ws_bulk_ai_tool()`, `assistant-bulk-work.md`, `workspace-bulk-create.md`): one change over the records a rule, a list or values name, or several new products or tasks. Code: `includes/workspace/assist_bulk.php`, tests `tests/workspace_assist_bulk_test.php`. It comes with the tool group `bulk`.
- Offered for the kinds whose area lets the job propose. Not in a list, whose turns are about one record each.
- What it may do stands by name in `ws_assist_bulk_operations()`; an operation that comes later is none until it is added there. Left out: deleting many; `generate`, which has a model write the words after the yes (the job gives them with `values`); `run`, which writes documents, ships or sends reminders, as the gate would be asked for a plain update. Orders are no kind of it at all. One record at a time goes through `propose_change`.

## What is each record asked?
- The job's gate, as a change of its own: "Do not touch", the narrowing, the area, the person's right, tier 3. A new product is asked as `product_new`. One record outside refuses the whole and is named, so the model sends it again without it.
- The records a rule finds are fixed as it is proposed (`scope` becomes `ids`): the yes covers those that were looked at, no record added since.

## How is it counted?
- Row by row, against the box's most changes and the site's changes a day: ten records are ten changes (`count` on the change in the conversation, `ws_assist_bulk_reach()` of the stored one). More than are left is refused whole with the number left.
- On the card it is one proposal; approved, it counts as applied only if it wrote a record (`workspace-flows-assist-bulk-nothing.md`).
- Sent again in one answer for the same records and field, it takes the earlier one's place and is not counted twice (`ws_assist_bulk_before()`); covering only a part of it is refused, as both would be applied one after the other. 10 % and then a corrected 5 % left two cards before (#22806).

## Who says yes?
- A person, whatever the area's level: `ws_assist_area_of()` has no area for the action `bulk`, the one place that holds it, so neither "Applies" nor the end of the time writes it. The box's deciders and the second pair of eyes see it as any proposal.
- It is written a slice at a time by the screens' tick and the Workspace job. The card stays waiting with "8 / 20 records" and the job goes on once the last is written (`ws_bulk_finish()` tells it). One that wrote no record and failed none (all were deleted since) is stored `stale`, so the box leaves by "Rejected", not "Changed" (`ws_bulk_ended_as()`); in a window it stays applied with "nothing was changed".

## What does the screen show?
- The row on the card is named by what is done; "See the difference" lists the records with what they hold and would hold: every row kept (50) to the person the flow runs for, the first five to another reader. No row is applied or taken out alone on a job's card.
- A trial proposes none and says "Would change: 9 records"; it counts there as in a run.

## Why is it not given to the Site keeper?
- What a keeper writes is checked against what its run read (`ws_keeper_unread_refused()`, `site-keeper-checks.md`), which reads `propose_change` and the page tools alone. `ws_keeper_tools_not()` names it; giving it means teaching that check the rows of a bulk change first.

Related: docs/memory/workspace/workspace-flows-assist-work.md, docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/workspace-flows-assist-limits.md, docs/memory/workspace/assistant-bulk-work.md
