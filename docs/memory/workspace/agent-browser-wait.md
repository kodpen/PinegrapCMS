---
name: agent-browser-wait
description: held_until's third use: a request waiting for the person's browser (a Studio Console line, a page's check) is held, the loop goes on; start, step, answer, watchdog, edit hold
module: designer_ai_console
---

## Which uses does ws_ai_requests.held_until have?
- The edit hold (`agent-edit-hold.md`), files sent together (`workspace-file-groups-agents.md`) and, since SA9, a call waiting for the person's browser. Every picker passes a held request by (`ws_edit_hold_free_sql()`).
- Architect (2026-12-12, channel request 1070): no schema and no new status. A waiting request stays `running` for everyone but the pickers; a new ENUM value would have to be learnt by every place that counts open requests.

## How does a wait start?
- Two kinds. `console`: `console_run` (`designer/designer-console-assistant.md`), 600 s (`PG_DESIGN_AI_WAIT_SECONDS`). `check`: `check_design` or an answer that is about to go (`designer/studio-assistant-check-in-request.md`), 30 s (`seconds` of the wait).
- A tool answers `wait`. `ws_ai_step()` writes `browser_wait` (call id, kind, line, why, until) into `ai_state` instead of a tool message, saves, and `pg_design_ai_wait_hold()` sets `held_until` to until.

## What does a step meet?
- At its start (`pg_design_ai_wait_step()`), before an attempt is counted: still waiting, `held_until` is set again (an edit hold's end may have cleared it) and the step returns `step`, so the loop takes the next request; never `held`, which stops the whole queue. Run out: a Console call is told "did not answer in time"; a check goes on without the browser and is not asked for again in that request.

## How is it answered?
- A check: panel action `ai_look_check` (`ws_design_browser_panel()`). Each action answers its own kind alone (`$kind` of `pg_design_ai_console_answer_check()`), and both write with `pg_design_ai_wait_write()`.
- A Console line: panel action `ai_console_result` (`pg_design_ai_console_answer()`, which loads the Workspace first: the panel action runs before it): only the asker, a designer, on the running request, for the waiting call id, before its end (`pg_design_ai_console_answer_check()`). It writes the tool result, `held_until = 0`, `claimed_at = now` (else a long wait reads as stale), compared against the `ai_state` it read. The Studio's next `ai_status` poll carries the loop on.

## What about the watchdog and an edit?
- `ws_ai_watchdog()` leaves a held request out of its stale query. `WS_AI_STALE` 900 s, the longest wait 600 s.
- A saved message restarts the request (`ai_state` NULL): a late answer is refused, "The assistant is no longer waiting for this line. Nothing was run for it.". The line under a channel message reads `held_until` alone; a browser wait never stands on a channel request (only a Studio request, `message_id` 0, gets `console_run`).

Related: docs/memory/workspace/agent-edit-hold.md, docs/memory/designer/studio-assistant-check-in-request.md, docs/memory/designer/designer-console-assistant.md
