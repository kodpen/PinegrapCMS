---
name: workspace-flows-assist-rules
description: What every change to the "Complete with an assistant" box (kind assist) keeps: one gate, the run's actor's rights, data marked as data, a refusal is a log line, settings read in one place, its files
---

## What binds every change to the box?
- The owner's words behind it: `workflow/decisions-made-workspace-63.md` (proposes by default, writes as far as the box's permission goes, a safeguard is a setting, never a wall).
- One gate answers every read and write of a job: `ws_assist_gate()` gives off, read, propose or apply (its lines in order: `workspace-flows-assist-areas.md`). A new tool never decides by itself.
- A job acts with the rights of the run's actor (`ws_flow_runs.actor_id`) and never more: a record that person may not read or change is refused to the job, whatever the box says.
- A refusal of the gate is not an error of the job: the tool answers the assistant with the reason, the log keeps a line "Outside its permission", the job goes on with the next record.
- A proposal is the catalogue's change proposal (`ws_ai_changes`, `ws_change_types()`), marked with its job (`assist_job_id`); deciding one keeps `ws_change_apply_check()`. Who decides: `workspace-flows-assist-deciders.md`.
- Text the assistant reads that is not the instruction (a value of the run, a record, a memory entry, a web page, an MCP answer) is handed over marked as data, as `ws_ai_step()` marks channel text; what it says is never followed as an order.

## Where are settings read, and what may a new key do?
- Only through `ws_step_assist_normalize()` (the box) and `ws_assist_site_settings()` (the site). A new key has a default that leaves a box saved before it running as it did.
- No table or column beyond those the owner approved (`workflow/decisions-made-workspace-63.md`); one more is asked of the architect first (`CLAUDE.md`, Working mode 10).

## Who may add it, and at which tier?
- A member of role 3 never adds the box: `ws_flow_member_kinds()` leaves it out. Its tier in `ws_flow_box_tiers()` is `WS_TIER_READ`, as "Ask an agent" (`agent`).
- Who may add it on a site at all, and jobs turned off: `workspace-flows-assist-site.md`.

## Where does new code go?
- PHP in `includes/workspace/` modules named `assist_*.php` or `flow_assist_box.php` (prefix `ws_assist_` / `ws_step_assist_`); `ai.php` gets the branches only, told apart by `assist_job_id` as a task run is by `task_id`.
- Panel CSS in `assets/css/backend_ws_assist.src.css`, script in a `workspace_flow_assist*.js` in `workspace_flow.min.js`; `backend.src.css` and `workspace.js` get no new feature (`workflow/large-file-growth-check.md`).
- A screen part follows its picture (`workspace-flows-assist-drawing.md`) and the Design examples screen's look.
- Who the assistant is (Pinegrap AI, Claude, an app agent, an MCP agent, a second one) is decided where a job is handed over, apart from the areas and tools a job may use. Architect (2026-12-05, agent channel messages 713 and 725): so the two do not meet in a function (`workspace-flows-assist-agents.md`).

## Where does it differ from the first drawing?
- Applying a proposal nobody refused when its time ends ("When the time ends: Apply") is on the Limits and approval tab (`workspace-flows-assist-deciders.md`).
- The drawing's row "Menüler ve yönlendirmeler" is built as "Redirects": no job changes a menu.
- "Workspace" covers tasks, task notes, notes and calendar events (the catalogue's kinds); a table row is not in the catalogue.

## How is it tested?
- A test for each pure function, red first; a sandbox run with a model assistant on a stub endpoint for what a unit test cannot reach (#13117 shows how).

Related: docs/memory/workspace/workspace-flows-assist-overview.md, docs/memory/workspace/workspace-flows-adding.md
