---
name: assistant-studio-own-plans
description: "Read my plans" in the Page Design Studio's Assistant tab: where its switch and its sign stand, when read_my_plans is given there, who sees a proposal that may hold a plan's words
module: designer_ai_talk
---

## Can the Studio's assistant read a person's own plans?
- Pinegrap AI, with the talk's own functions (`ws_ai_own_plans_*`, `assistant-own-plans.md`): only the plans of the person who asked, only while their "Read my plans" is on. Claude's talk has no switch there either.
- It is the same switch, off until pressed and kept in the session: turned on in the panel's column it is on in the Studio, and every open tab follows it.
- A change to a plan (kind `own_plan`) is proposed too; its card stands under the request's card, never beside the page's Apply.

## Where do the switch and its sign stand?
- The switch, with its help line, under the open Context row; the pill "Reading my plans" with "Stop" below that row, in sight while Context is shut.
- `pg_assistant_plans.js` draws both. The tab gives it its places (`menu`, `row`, `field`, `post`) in `drawPlans()` of `designer_ai.js`; the words come with the talk's head (`pg_design_ai_tab_plans()`).

## When is read_my_plans given?
- With the first step of a request asked while the switch is on: it stands in no group of `load_tools`. A page request without it is sent 33 tools as before, with it 34 (sandbox, 2026-12-26).
- The rule of the plans joins the Studio's instructions (`ws_ai_studio_rule()`).

## Who sees what came from a plan?
- The person who asked. The tab's calls refuse everybody else (`../designer/studio-assistant-calls.md`).
- A page proposal keeps the answer's first words as its summary, and its changes may hold a plan's words. It stands in the asker's own talk, so the Studio's gate (`pg_design_ai_proposal_open()`) opens it to them alone.
- That gate lets an application read what it made. A proposal of a request that knows a plan (`own_plans_read`) is therefore kept with `app_id` 0 (`pg_design_ai_store_proposals()`): the key of Pinegrap AI's application opens none.
- "Go on" carries the stopped request's conversation, from before New conversation too, so the new request takes its mark (`ws_ai_own_plans_keep()`, third argument). The switch itself is never carried.

Tests: `tests/assistant_studio_own_plans_test.php`.

Related: assistant-own-plans.md, assistant-studio-records.md, assistant-windows-list.md, ../designer/studio-assistant-calls.md
