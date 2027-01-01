---
name: assistant-bulk-work
description: Work given out or changed as one bulk card (AA5): task and plan_item rows, tasks changed by filter or hand-over, refused rows named, one row applied alone, Undo of the whole card
---

## What is one card of work?
- A bulk change of the kinds `task` and `plan_item`, in `includes/workspace/bulk_work.php` (`ws_bulk_work_is()`), called from `bulk.php`; steps on many orders stand on it too (`assistant-chain-many-orders.md`), and payment reminders (`assistant-chain-overdue-reminders-many.md`): `action` `create` with `rows`, or `update` of many. At most 200 rows (`WS_BULK_CREATE_MAX`), all kept on the card. One row alone is refused to an assistant (`assistant-one-job-one-card.md`).
- Pinegrap AI: `propose_bulk_change` (in the tool groups `change` and `task`). Claude and applications: `workspace.changes.propose` with `action` `bulk`, in a person's own talk too. A week's plan or a team's work is one card.

## Who checks and writes a row?
- Nothing of its own: `ws_changes_input()` when proposed, `ws_change_apply_record_check()` when applied, `ws_change_write()` for the write, so a task goes through `task_whole.php` (`assistant-whole-task.md`).
- `ws_changes_input()` marks a refusal of the kind's own check with `held`: that row is named on the card with its sentence and the rest stay (`left_out` in the model's answer). Any other refusal (an unknown field, a label that is not there) refuses the whole, naming the row, so the assistant sends it again.

## How are many tasks named and changed?
- `filter`: person (id or none), channel_id, department_id, status (open when left out), from, to, label, column, priority, search; only tasks the person sees. A key it does not know refuses the whole: left unread, it would widen the reach. Or `ids`. The tasks are fixed when proposed.
- `operation`: `set` (field and value, or `fields`), `values` (id => value, or id => fields), `hand_over` (`from`, the filter's person when left out, to `value`; others on the task stay). Plan items take ids or values only. No bulk delete.
- A new task with no `assignees` is the asker's own; `[]` leaves it to nobody.

## Row by row?
- Each waiting row has "Apply … alone" and "Leave … out" (`ws_assist_change_edit`, fields `apply_row` and `take_out`), not on a job's card. A row alone runs the card's own apply with one id; the card then waits again.
- Dismissing a card with rows applied closes it as applied: the others are left out, what was done is said.

## What does a row come to?
- `snapshot.rows`: key => state and reason (done, left, failed, lost, back, kept). `lost` is written before the write, so a request that dies there never writes the row twice.
- A record changed since the card was drawn is left out; a right lost since fails its row.

## What does Undo do?
- Whoever applied it, for 7 days (`ws_agent_undo_open()`): the rows written, the last first, by `snapshot.undo`. One changed since in a part the card wrote stays and is counted, and so does a task the card made that somebody else worked on (`ws_made_undo_worked()`, #23520).
- Each row is saved as it goes back; an Undo cut off is offered again after ten minutes for the rest (`ws_bulk_work_undo_release()`, #22610). Rows this person may not change stay applied, and the card keeps its Undo for whoever may (#23528). A leave applies the card when each row could be applied by it (`ws_bulk_work_leave_may()`).

## Who reads it?
- The person who asked sees the rows `ws_change_sees()` gives them, a new one always (`workspace-change-asker.md`); another reader the first five on the card, and under "Compare" all that it gives (`bulk-card-every-record.md`). The decision names counts and picked values, never words a person wrote.

## Where is it tested?
- `tests/workspace_bulk_work_test.php`, `workspace_bulk_undo_test.php`. PR #20007.

Related: docs/memory/workspace/assistant-whole-task.md, docs/memory/workspace/workspace-bulk-create.md, docs/memory/workspace/workspace-bulk-step.md
