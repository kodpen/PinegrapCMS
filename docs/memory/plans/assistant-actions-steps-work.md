---
name: assistant-actions-steps-work
description: Plan assistant-actions, steps AA4-AA8: a task whole in one proposal, work given out as one card, decisions and messages made tasks, plan items for people, a person's own plan drafted
---

## AA4 (M): a task whole in one proposal
- New task (`task` create and `propose_task`): `checklist` as a list of items, labels, column, due time, estimate, custom field values (`fields`), `refs`, `blocked_by`, department, reminder. The card lists the steps as steps.
- Task that exists: several items added, several ticked or cleared in one change and together with a description; an item is named by its text or its number.
- The route gains what it lacks: `checklist` on `workspace.tasks.create`.
- Written by `ws_task_create()`, `ws_task_update()` and `ws_task_item_add()`; the right to give work by `ws_can_assign_to()`.

## AA5 (M): work given out, or changed, as one card
- `ws_bulk_create_types()` (`includes/workspace/bulk.php`) gains `task` and `plan_item`: one card "Open 6 tasks" with a row each (what, who, when), "Apply all" or row by row, undone as one.
- `ws_bulk_types()` gains them for a change of many: a new person, day, status or column for the tasks a filter names ("everything of Maya's goes to Lucas").
- A row the asker may not give is refused with its sentence, the rest stay.
- Claude: the bulk form of `workspace.changes.propose` takes the same types, in a person's own talk too.
- The tool's text: a week's plan or a team's work is one bulk card, never ten answers.

## AA6 (M): from a talk to work
- `read_module` gains `decisions` (the route `workspace.decisions.list`: every channel the asker reads, by channel, day and word).
- Kinds: a message marked as a decision or a note (`ws_message_mark()`), a message's checklist item made a task, an approval asked on a task (`workspace.approvals.create`).
- A task made from a message, a thread or a decision carries it in `refs`, so the task opens its source and the message shows the task.
- The tools' text: to give out work from a conversation, read it, list what was decided, propose the tasks as AA5's one card with the source on each row.
- A meeting note's actions brought over (the screen's action `ws_meeting_transfer`) wait for AA21.

## AA7 (M): plan items for people
- `plan_item` create and update take `people`, `scope` (people, department, company), `department_id`, `meeting_url` and `contact_id`, as the route does; who may is decided by `ws_event_save_check()`.
- A timed item with no end ends an hour after its start, in `ws_event_save_check()` for the screen, the route and the kind alike (today 10:00, which refuses an afternoon start).
- The card names the people and the video call; several items are AA5's card.

## AA8 (M): a person's own plan drafted
- Owner (2026-12-23): the assistant prepares a plan for you. Only in the asker's own talk, with "Read my plans" on (`workflow/decisions-made-product-276.md`).
- Kind `own_plan`, create and update: title, days, times, note, repeat, and the roadmap's dated steps; written through the plans' own module and its gate (`ws_personal_plan_can_see()`), a step made a task by the screen's own function.
- Never for another person, never in a channel, a task, the digest or a flow; a delete stays the person's own.
- Claude: `workspace.personal_plans.create` and `.update` take `steps`; they answer a person's own connection only, as today.
- `ws_ai_parity()` drops the four `left_out` rows of personal plans; `workspace/assistant-plan-writes.md` is corrected.

## What do the five share?
- Each kind names its permissions (`tasks:read`, `tasks:write`) and whether a leave may apply it (`ws_talk_leave_kinds()`): a delete and a message to a person outside the team ask every time.
- Screen check: the talk's cards on a sandbox, with two people of different rights.

Related: docs/memory/plans/assistant-actions.md, docs/memory/workspace/assistant-plan-writes.md
