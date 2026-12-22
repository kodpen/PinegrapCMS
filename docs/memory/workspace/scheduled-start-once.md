---
name: scheduled-start-once
description: A start waiting in ws_scheduled_queue whose request died is taken again after 10 minutes and does its work once: the queue start key, the run the row remembers, what stops half way (#17816)
---

## What went wrong?
- A request that died while it carried out a start (somebody joined a channel, one action started another) left the queue row at `taken`; `ws_scheduled_run()` puts it back to `waiting` after `WS_SCHEDULED_LOCK` (600 s) and everything ran again: a flow started twice, the newcomer was welcomed twice, a message was posted or a task opened twice.

## What key does a flow start under?
- `ws_scheduled_queue_start_key()`: `queue:<row id>-<second it was written>`, for a join and for a start another action's chain wrote; the same however often the row is taken. The same person joining again later is a new row, so a new start.
- An event's start gets none from the queue: its key is made in `flow_anchors.php`. Runs written earlier keep their `sched:<run id>` key.

## What does a row taken again do?
- `ws_scheduled_execute()` writes its run on the queue row (`context`: `run_id`, `run_anchor`) through `ws_scheduled_queue_began()`, after the run reads as open and before anything is done. `ws_scheduled_queue_again()` decides:
  - no run begun: runs.
  - run ended: only the row is closed.
  - run open, begun for a flow's anchor: goes on with the same `ws_scheduled_runs` row; the key finds the flow run.
  - run open, an action not converted into a flow: failed, "The action stopped half way and may have done its work, so it was not tried again.", its follow-ups not run. The same rule as a flow's box (`ws_flow_stale_action()`).
- `run_anchor` says what the run was begun as: `ws_scheduled_convert_due()` runs before the queue is read and may have turned the action into a flow meanwhile.
- A context the TEXT column cannot hold with the run in it is left as it was; a flow still has its key.

## What is not covered?
- An action or a scheduled message carried out at its own time has no queue row: `running_at` lets it be claimed again after 600 s, and it posts again.

## How is it tested?
- `tests/workspace_scheduled_start_once_test.php`. To see it on a sandbox: a trigger that sleeps in the UPDATE of `ws_scheduled_runs` (`finished_at > 0`) or `ws_scheduled_queue` (`done`), `kill -9` the PHP process, KILL the held query, set `taken_at` and `running_at` back 600 s, run again.
