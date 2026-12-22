---
name: scheduled-start-once
description: Done once although its request died: a start waiting in ws_scheduled_queue (start key, #17816), a scheduled message or action at its own time or by hand (ws_scheduled_settle(), #17842)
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

## And what is carried out at its own time, or by hand?
- It has no queue row: it was posted, sent or opened again after 600 s (#17842). Now a run is begun in the second the row is claimed, so `running_at` names it (`ws_scheduled_runs.started_at`); a scheduled message writes its run before it posts too.
- `ws_scheduled_settle()` reads that before `ws_scheduled_execute()` or a conversion (`ws_scheduled_convert()`) claims the row again; `ws_scheduled_left_behind()` decides:
  - no run begun: runs.
  - run ended: only the row is closed (a posted message is deleted, an action gets its next state).
  - run open: failed with the same sentence, follow-ups not run, its creator told in the inbox. One that repeats goes on to its next time; a one-time action or a message stays as failed.
  - begun by hand before the time of an action that repeats, or of one with no time of its own: told as failed, and this time is carried out.
- The run is closed first, the row after it by a write that matches the old claim: of two requests one tells it.
- Left out: a flow's anchor (its start key names the time) and a run another action's chain began (its queue row closes it).

## What is not covered?
- A message whose Send now died before its time is told as failed at that time, or when Send now is pressed again; until then Edit and Delete answer "It is being posted right now."

## How is it tested?
- `tests/workspace_scheduled_start_once_test.php`. To see it on a sandbox: a trigger that sleeps in the UPDATE of `ws_scheduled_runs` (`finished_at > 0`) or `ws_scheduled_queue` (`done`), `kill -9` the PHP process, KILL the held query, set `taken_at`, `running_at` and the run's `started_at` back by the same 700 s, run again. An action stays unconverted while `convert_refused_at` is now.
