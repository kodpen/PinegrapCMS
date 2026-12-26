---
name: assistant-own-plans
description: "Read my plans": Pinegrap AI reads a person's own plans only in their own talk while their switch is on; the switch, the request's mark, read_my_plans, what keeps a plan's words out of channels
module: assistant_panel
---

## What is it?
- Owner (2026-12-21, `workflow/decisions-made-product-276.md`): with the person's own permission, only in their own talk. Built as step PP20 of `plans/pinegrap-ai-claude-parity.md`.
- "Read my plans" is a checked item with its help line in the "…" menu of the panel's Assistant column and of the talk with Pinegrap AI in the Workspace (`assets/js/pg_assistant_plans.js`). Claude's talk has none.
- While on, the Context row of every place that draws the talk shows the pill "Reading my plans" with "Stop" (`.pg-assistant-reading-plans`); a holder without a Context row gets one for the pill. `mount()` calls `pgAssistantPlans.detach()` first, so a talk drawn into the same place (Claude's) gets neither.
- `workspace.js` draws the Workspace's menu and disables its button until the talk has a line; the script adds its item from outside, opens the button and leaves New conversation disabled.

## Where is the switch kept?
- `$_SESSION['pg_assistant_panel_plans']`, off for everybody, written only by `api.php assistant_talk_plans` (`ws_ai_own_plans_keep_switch()`). Every open tab follows the kept answer (BroadcastChannel "pg_assistant_plans"). No schema.
- `assistant_talk_open` answers `plans` (on and the words), null for Claude and before the plans' schema step.
- The process that runs a request cannot read a session: a line or file sent while it is on marks its requests, `own_plans` in the request's work file (`ws_ai_own_plans_keep()`). Turning it off takes the mark from the person's open requests, so a running one reads no more.

## When is read_my_plans offered?
- `ws_ai_own_plans_allowed()` (`includes/workspace/ai_own_plans.php`, pure): the mark, the asker's own open talk with Pinegrap AI, the asker on the team. Never a note, task, flow job or MCP server request. The Studio's tab: `assistant-studio-own-plans.md`. Asked again when the tool runs, so a call written as text is refused too.
- Arguments: `from`, `to` (the API's span) or `id`. At most 60 plans and 11,000 characters (`ws_ai_own_plans_fit()`: a tool's answer is cut at 12,000), the rest counted in `more`; a note cut to 300 characters in a list and whole by id.
- A repeating plan is one line with its first 31 times on the days read, `more_times` counting the rest; read by id it has its times of the coming year (`ws_ai_own_plans_coming()`).
- Only the asker's own (`ws_personal_plan_can_edit()`), through `ws_personal_plan_for_reader()`; a plan read by its id has its steps. Writes: `assistant-own-plan-writes.md`.
- Every request's system text says where plans are read and how (`ws_ai_own_plans_rule()`).

## How do a plan's words stay in the talk?
- A request that got a plan is marked `own_plans_read` in its work file, and so is every later request until New conversation, switch on or off, as it is told that answer (`ws_ai_own_plans_keep()`, `ws_ai_own_plans_since()`).
- A marked request may not propose a change a channel's members get (`ws_ai_own_plans_channel_kinds()`: channel, channel_file, channel_note, memory, message_file, note_word), nor write a task note at once (`add_task_note` has no card): it is told to propose a `task_note`.
- "Remember" lets a channel request read the asker's talk (`assistant-talk-channel-consent.md`): there the assistant's lines after the line whose request first read a plan are left out, until New conversation, and no card of the talk is read. The person's own lines stay.
- A new kind of change that reaches a channel goes into `ws_ai_own_plans_channel_kinds()`.
- Anything else (a task's text, say) is only told to the model, and goes through the card the person approves.

## Tests?
- `tests/assistant_own_plans_test.php`.

Related: assistant-plans-think-hunt.md, workspace-personal-plans-api.md, assistant-screen-view-switch.md, assistant-talk-rules.md, pinegrap-ai-parity-register.md
