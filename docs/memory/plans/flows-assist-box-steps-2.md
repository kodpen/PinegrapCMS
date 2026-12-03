---
name: flows-assist-box-steps-2
description: Plan flows-assist-box: what the steps AB4-AB6 of the "Complete with an assistant" box change (over a list, the work card, the run record)
---

## What does AB4 change (over a list)?
- `assist_list.php`: the source registry (a form's submitted records, pages), the three filters, the cursor, the hash and the skip; items written at the start, one request an item, the time and change limits ending a job with records left.
- The Job tab gets "Over a list", "Which records" with "Preview", the two switches and the number a run. Preview answers the count and the first five titles and calls no assistant.
- Tests: the cursor over three runs and around the end, skip by hash, a changed record looked at again, each filter, the limits, an empty list ending "Nothing to do" with no call.

## What does AB5 change (the work card)?
- `assist_card.php` and the channel's script: the one card a job posts, drawn from the job and its items in its four states, read again with the channel's tick; a row's approve and dismiss through today's decision routes; "Approve all" and "Dismiss all" as one request deciding each change the viewer may decide; "Stop".
- The reply of AB3 goes: the card is the job's only message. Outputs complete, `items` walkable by "For each".
- `WS_ASSIST_READY` and its not-offered line go: the box is offered. A flow template is not added (the ready flows are Phase 3).
- Tests: each state's data, bulk decision skipping what the viewer may not decide, Stop keeping what is done, outputs within the runner's limits.

## What does AB6 change (the run record)?
- The log lines written by AB3 to AB5 are drawn in the flow's run view for a box of this kind: figures, the log, the link to the card (`workspace/workspace-flows-run-view.md`); `ws_flow_run_get` carries the job's record only for who may see the run.
- The log's folding at its limit, and the tokens of each request summed onto its item and job.
