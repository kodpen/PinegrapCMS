---
name: assistant-screen-fill-claude
description: Claude reads and fills the open panel form from the panel's talk: the fields of GET …/screen, fill of POST …/answer, whose screen, what is refused and with which code
module: assistant_panel
---

## How does Claude fill the fields of the open screen?
- `GET /workspace/claude/requests/{id}/screen` answers `fields` beside the text: the lines Pinegrap AI gets as `screen_fields` (`ws_ai_fill_look_text()`), so what a field type adds there (variants, a field behind a switch) reaches Claude unasked.
- `POST /workspace/claude/requests/{id}/answer` takes `fill`, a list of {key, value}. `includes/workspace/ai_screen_fill_claude.php`; the check is `ws_ai_fill_check()`, the keeping `ws_ai_fill_run()`: no rule of its own. Card, "Undo" and the browser's checks: `assistant-screen-fill.md`.
- The answer's `fill` says `fields` (how many), `not_written` and `unsure` (key, why). `?dry_run=true` says the same before anything is posted, since Claude's words go with the fill.

## Which requests may?
- `ws_claude_fill_refused()`: open, claimed (`running`), asked in its person's own talk from the panel's column (`asked_place` starts with `panel`), the switch on, the column open. Never a line sent from the Workspace, the Studio, the canvas, a note, a task or a flow job.
- 409 `closed`, else `screen_` and `not_claimed`, `not_talk`, `not_panel`, `off` or `shut`. The screen route itself answers 409 `not_claimed` before the claim.
- An item with any other key (a person, a screen) or no value is a wrong shape. That, or no field left to write, is 422: nothing is posted and the request stays open.

## Whose screen, is the switch on, is the column open?
- One function for every road: `ws_ai_screen_reach($user_id)` (`ai_screen.php`), '' or `off` or `shut`. The road over MCP asks it with the connection's person (`assistant-screen-mcp.md`).
- It loads `includes/fn/assistant_panel.php` itself. Symptom before: the external API does not load that module, so Claude's look always answered "the person's Assistant column is shut".

## In which order does an answer write?
- Checked before anything; then in one transaction the request closed, the fill kept and the line written, so the column that draws the line has the values ([[agent-answer-with-close]]). A fill that passed the check and cannot be kept is 409 `screen_changed`. A line that cannot be written leaves the request open and takes the fill back; one left by a process that ended is taken back by the next answer.

## What does the brief say?
- `ws_claude_fill_told()`: `fill`, how values are written by type, and the fields of the last look. Nothing of either route while the switch is off. The routine's instructions (`claude.php`) name neither, as they do not follow the switch.

## How is it tried on a sandbox?
- PHP's server needs `PHP_CLI_SERVER_WORKERS` (a look waits for the column's own call); config's `ws_claude_hold_until` in the future keeps the routine from being called.
- A script's click does not save a filled form: the writer holds what scripts send until a real press.

## Tests?
- `tests/assistant_screen_fill_claude_test.php`.

Related: assistant-screen-fill.md, assistant-screen-look.md, claude-talk-tools.md
