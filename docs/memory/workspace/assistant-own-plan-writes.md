---
name: assistant-own-plan-writes
description: Pinegrap AI drafts a person's own plan (kind own_plan: days, times, repeat, roadmap steps) only in their own talk with "Read my plans" on; its gate, card and Undo
---

## How does the assistant write a person's own plan?
- Owner (2026-12-23, `workflow/decisions-made-product-313.md`): the assistant prepares a plan for the person who asks, in their own talk and by their own switch.
- Kind `own_plan` of `includes/workspace/ai_plan_kinds.php`, create and update, applied by the person with the button on its card. It has no delete: a plan is deleted by its owner on My calendar.
- It saves through `ws_personal_plan_write()` (`personal_plan_steps.php`), as the API's create and update do: the plan and its steps are checked together (`ws_personal_plan_write_check()`) before either is written, with the refusals of the drawer's save.

## Where may it be proposed?
- `ws_ai_pk_talk_refusal()`: the asker's own talk with Pinegrap AI, not Claude's, a channel, a task, a note or a flow; and while "Read my plans" is on (`ws_ai_pk_place_refusal()`). Claude writes a plan over the API, on the person's own connection.
- Only the owner: `ws_change_allowed()` asks `ws_personal_plan_is_own()`. An id is one `read_my_plans` gave in this run. No application key reads or proposes the kind (`ws_api_claude_record()`, `ws_proposal_closed_change()`).
- What a plan says is shown only to the person it was drafted for (`ws_change_sees()`), and the decision line names no plan ("Your plan").

## What does a change of one field keep?
- Everything else, the reminder and who may see the plan among it (`ws_ai_pk_own_plan_data()`). A new plan is "Only me" with no reminder.
- `start_time` alone lasts an hour; with neither a time nor `all_day` the time is asked for. Days and times are in the site's time zone, as on My calendar.
- Repeat: `repeat_until` and `repeat_count` take each other's place (`ws_ai_pk_own_plan_repeat()`). The whole series changes; one time alone is changed on My calendar. A repeating plan takes no steps.

## How are the steps sent?
- `steps` is the whole roadmap. `ws_personal_plan_steps_laid()` lays it over the present one: what a step known by its id leaves out stays, an id the plan does not have is a new step, a step left out is removed, and one tied to a task keeps the task's mark. A step may fall after the plan's end, as on the screen.
- A proposal keeps the laid list (`ws_ai_pk_own_plan_sent()`), so the card draws a row a step (`ws_ai_pk_step_rows()`): "New step", "Removed step", a changed one with its old line. "Compare" shows a step that stays on both sides (`stands`).
- An update's card names the plan by its title, to its owner only (`ws_change_reader_name()`).
- A step is made a task on the plan's own drawer ("Make a task").

## What does Undo bring back?
- `ws_ai_pk_own_plan_back()`: a new plan is deleted, a changed one gets its values and steps back; a removed step comes back as a new row, tied to its task again.
- Not brought back: times of a series changed or skipped alone, which a changed frequency lets go.

Tests: `tests/workspace_ai_plan_kinds_test.php`, `tests/workspace_personal_plan_steps_test.php`. PR #19450.

Related: assistant-plan-writes.md, assistant-own-plans.md, workspace-personal-plan-roadmap.md, workspace-personal-plans-api.md
