---
name: personal-plan-steps-hunt
description: Bug hunts of a personal plan's roadmap steps, customer and team templates (2026-12-08; 2026-12-22, #17578): steps lost on an early Save, in two tabs or with a repeat; what read clean
---

## What was read on 2026-12-08?
- `personal_plan_steps.php`, `personal_plan_contact.php` and `workspace_my_calendar_roadmap.js` whole; the drawer's customer field and `submit()`; the plans in `customer_history.php`.

## What was fixed on 2026-12-08?
- A step whose task was deleted shows an open done box again, but its tick was dropped on save: the save kept `done_at` of every step that had a `task_id`, alive or not. `ws_personal_plan_step_done_at()` (pure) leaves the column only while the task still exists.
- The customer card's "Roadmaps" and the history read the plans naming a contact with a LIMIT, then dropped those the gate refused (a whole-team plan of somebody who left the team). The card then showed fewer than 5, and a history page skipped visible plans behind the dropped rows for good. `ws_personal_plans_of_contact_where()` (pure) puts the gate's team rule in the query.

## What read clean on 2026-12-08?
- The steps' clean (order, empty rows, day check, 50 at most), progress and the bar's leading done run; "Make a task" finding the saved step past untitled rows; "Move the following steps too"; tying a task only to a step of the owner's plan.
- Naming a customer (only the owner, a new one only when they may open it, the one named may stay); the copy's shift across a clock change; the export (whole-team plans alone).

## What was left?
- An all-day one-day plan draws every dated step at the bar's middle, also a step on another day: a look question.
- A step re-tied after its task was deleted keeps the own mark it had before the first tie: harmless, the drawer shows it.
- A done task deleted for good leaves its step open: the step's own mark was never set (`workspace-personal-plan-roadmap.md`, a decided behaviour).
- A step removed in one tab comes back when an older tab that still lists it is saved: words are kept rather than lost.
- A plan moved to other days keeps its steps' days (`workspace-my-calendar-move.md`).

## What was fixed on 2026-12-22?
- A Save before the steps were read (or after a failed read) sent an empty list and deleted every step; the bar stood full meanwhile. Now it waits, and a failed read is never written over.
- Two tabs of one plan: the older one's Save deleted the steps the other had added. The save now sends `known` (`ws_personal_plan_steps_left_out()`, pure).
- The tick of a step whose task is in the bin was dropped on save: the drawer reads live tasks, the save read all.
- "Make a task" or "Save as team template" pressed twice wrote a new step twice, opened two tasks or made two templates. One save at a time in the plan drawer (`submit()`).
- A repeat chosen on a plan with steps: typed steps of a new plan were dropped without a word, and removed steps still refused the rule (`workspace-personal-plan-repeat.md`).
- Removing a step, or moving a day with "Move the following steps too", left the keyboard on the page or on the hidden date field.
- "In place of" missed a maker's own template older than the team's latest 100; a template deleted meanwhile was called somebody else's; at 390 px the select cut the title (it has its own row now).

## What read clean on 2026-12-22?
- The gate on every read and write; a reader who may not see the task gets no number, status or id of it.
- "Move the following steps too" over month ends, a leap day and clock changes (calendar days in UTC); done steps move as well, as decided.
- A template across clock changes, a step with no day, 20 steps, the longest title; no note, customer or people go into a template.
- Who sees, changes and deletes a template; a deleted account's plans and steps; the export; no route of the API or MCP and no reading of Pinegrap AI gives the steps.
- The drawer at 1,440 and 390 px, light and dark: no steps, all done, twenty steps, a tied step, somebody else's plan.
