---
name: assistant-own-plan-writes
description: Pinegrap AI drafts a person's own plan (kind own_plan: days, times, repeat, roadmap steps) only in their own talk with "Read my plans" on; its gate, card and Undo
---

## How does the assistant write a person's own plan?
- Owner (2026-12-23, `workflow/decisions-made-product-313.md`): the assistant prepares a plan for the person who asks, in their own talk and by their own switch.
- Kind `own_plan` of `includes/workspace/ai_plan_kinds.php`, create and update, applied by the person with the button on its card. It has no delete: a plan is deleted by its owner on the calendar.
- It writes through the plans' own module (`ws_personal_plan_save()`, `ws_personal_plan_steps_save()`), so the screen, the route and the kind refuse the same data with the same sentence.

Related: assistant-plan-writes.md, assistant-own-plans.md, workspace-personal-plan-roadmap.md, workspace-personal-plans-api.md
