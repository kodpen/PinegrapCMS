---
name: assistant-plan-items-for-people
description: The assistant plans for people, a department or the whole company, with a video call and a visit's customer (AA7); an item without an end takes an hour; what the card shows, refuses and undoes
---

## What does a plan item's change take?
- `plan_item` create and update take `people` (user ids), `scope` (people, department, company), `department_id`, `meeting_url` and `contact_id`, as `POST` and `PATCH /workspace/plan-items` do. The fields are in `ws_ai_wk_kinds()`; the values become the writer's data in `ws_ai_wk_plan_data()` (create) and `ws_ai_pk_plan_data()` (update).
- A create that names nobody is for the person who applies it. An update keeps what it does not name; an empty `meeting_url` or a `contact_id` of 0 takes the call or the customer away.

## Who may plan for whom?
- `ws_event_save_check()` alone decides, for the screen, the route and the assistant, and its words are the refusal: the company by whoever manages the Workspace settings, a department by its lead, other people by whoever may assign work to them (`ws_can_assign_to()`: the lead of their department, or the right to assign to anyone), a customer only by who may open the contact.

## When does an item without an end end?
- An hour after its start, in `ws_event_save_check()`: 15:00 ends 16:00, 23:30 ends 00:30 the next day. With a later end day named, it ends on that day at the hour after the start's.
- Before, it ended at 10:00, so an afternoon start was refused with "The end has to come after the start.". An end that is given and lies before the start is still refused.
- A timed item proposed without a start time starts at 09:00, and its card says so. A time beside a whole-day item (leave, a holiday, `all_day`) is refused when proposed, not dropped in silence (`ws_ai_pk_plan_sent()`, #22659).

## What is left out in silence?
- What the route leaves out too: a person who is not on the team, a customer on an item that is no visit, people on an item for a department or the company. The kind's guide says which field counts when, and no second check refuses it, so the three doors answer alike.

## What does the card show?
- People, the department and the scope by name (`ws_ai_pk_show()`), the call by its address, the customer by the contact's tag, resolved for each reader (`ws_change_point_show()`): whoever may not open the contact reads "A customer", and so does everybody for the customer an update replaces.

## How is it undone?
- Moving an item to the company drops its people, making a visit a meeting drops its customer. `ws_ai_pk_plan_keep()` writes every field the write moved into the applied change, so its card shows them and Undo puts them all back.
- An item that named nobody goes back by its scope alone (`ws_agent_undo_reverse()`): the people field takes no empty list.

Related: docs/memory/workspace/assistant-plan-writes.md, docs/memory/workspace/agent-risk-tiers.md, docs/memory/workspace/workspace-plan-drawers-look.md
