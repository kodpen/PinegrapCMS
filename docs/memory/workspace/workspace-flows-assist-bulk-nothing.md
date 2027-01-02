---
name: workspace-flows-assist-bulk-nothing
description: A bulk change of a flow's assistant that wrote no record is not counted as applied: what Approve all says, the card's pill, the job's counts and outcome, the run record
---

## What did "Approve all" say of a bulk change that wrote nothing? (#22826)
- "1 change applied.", while its row said 0 records. `ws_change_apply()` answers ok once a bulk change is started; what it wrote is known only to `ws_bulk_finish()`, which closes one that found none of its records as `applied` with `done` 0.

## How are the changes counted now?
- Approve all reads each pressed change again after the last press (`ws_assist_decided_as()`), so the count is what the rows hold, not what the presses answered:
  - written: "{n} changes applied."
  - a bulk change that wrote no record: "Nothing was changed.", or "{n} changed nothing." beside others
  - one the write refused (status `failed`), a bulk change whose every record was refused among them, and one that still waits after a refused press (`ws_assist_decide_each()`): "{n} could not be applied."
  - one gone stale: the record changed meanwhile, said of this one only.
  - one of more records than a slice, still `applying`: "{n} still being applied."
  - under Partial approval "Apply none" the last yes writes every proposal, and all of them are counted.
- One that wrote some of its records is one applied change, as before; its row and the message under the card say how many records.

## What do the job and its card count?
- `ws_assist_changes_weighed()` marks an applied bulk change that wrote nothing (`nothing`), and `ws_assist_counts()` counts it with the proposals not applied, as one gone stale. So a job with no other change ends `rejected`, not `changed`: the flow leaves on the arrow of a run that changed nothing, the pill, the box's `count` and the closing sentence agree.
- Every reader that counts a job's changes passes them through it: the settling, the card, the closing words, the run record, the Site keeper's runs, the API.
- The row adds "nothing was changed" or "2 could not be changed" (`ws_bulk_outcome()`), as a card in a conversation does. The run record says "Nothing was changed." for the decision.

Tests: `tests/workspace_assist_bulk_nothing_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-bulk.md, docs/memory/workspace/workspace-flows-assist-card.md, docs/memory/workspace/workspace-bulk-scope-and-empty.md
