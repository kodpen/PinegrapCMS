---
name: bug-hunt-areas-personal-plan-steps
description: The bug hunt of a personal plan's roadmap steps and customer (2026-12-08): a deleted task's step tick and the card and history losing plans to the limit fixed
---

## What was read?
- `includes/workspace/personal_plan_steps.php` and `personal_plan_contact.php` whole; `assets/js/workspace_my_calendar_roadmap.js` whole; the plan drawer's customer field and `submit()` in `workspace_my_calendar.js`; the `ws_personal_plan_*` actions in `actions.php`; `ws_event_contact_pick()` / `_of()`; the plans in `customer_history.php` (read only); `tests/workspace_personal_plan_steps_test.php`, `workspace_personal_plan_contact_test.php`.

## What was fixed?
- A step whose task was deleted shows an open done box again, but its tick was dropped on save: the save kept `done_at` of every step that had a `task_id`, alive or not. `ws_personal_plan_step_done_at()` (pure) leaves the column only while the task still exists.
- The customer card's "Roadmaps" and the history read the plans naming a contact with a LIMIT, then dropped those the gate refused (a whole-team plan of somebody who left the team). The card then showed fewer than 5, and a history page skipped visible plans behind the dropped rows for good. `ws_personal_plans_of_contact_where()` (pure) puts the gate's team rule in the query.

## What read clean?
- The steps' clean (order, empty rows, day check, 50 at most), progress and the bar's leading done run; "Make a task" finding the saved step past untitled rows; "Move the following steps too"; tying a task only to a step of the owner's plan.
- Naming a customer (only the owner, a new one only when they may open it, the one named may stay); the copy's shift across a clock change; the export (whole-team plans alone).

## What was left?
- An all-day one-day plan draws every dated step at the bar's middle (the bar has no width), also a step on another day: a look question, no fault in the data.
- A step re-tied after its task was deleted keeps the own mark it had before the first tie: harmless, the drawer shows it.
