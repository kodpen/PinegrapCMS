---
name: assistant-screen-look
description: Looking at the screen again while a request runs: look_at_screen and Claude's /screen route, the switch stamp, the ask answered by the column's next sync
module: assistant_panel
---

## What is it?
- After "Watch my screen" as text (`assistant-screen-view.md`): an assistant reads the person's screen again while it works, as it is now.
- Pinegrap AI: the tool `look_at_screen` (`includes/workspace/ai_screen.php`), no arguments. Claude: `GET /workspace/claude/requests/{id}/screen` (`workspace.claude.requests.screen`, `api_claude.php`, workspace:read, no MCP; outside a talk: `assistant-screen-mcp.md`). One function behind both: `ws_ai_screen_look()`. Claude's needs the request claimed (409 `not_claimed`).
- Both are named in the talk's brief while the switch is on (`ws_ai_screen_told()`, after the `screen_view` block).

## When is it offered?
- Only on a request of the asker's own talk (not a note, task, flow job or MCP server request) while the asker's switch is on (`ws_ai_screen_offered()`). Not in any tool group: given from the first step.
- Off or with the column shut it answers "The screen cannot be seen" with the reason (`ws_ai_screen_refusal()`: off, shut, late). Nothing here turns the switch on: only the person's own press does, on the eye or on the question of `assistant-screen-question.md`; the "off" text names that question where it is offered and says never to ask in words.

## How does the running process know the switch?
- The switch lives in the session (`$_SESSION['pg_assistant_panel_watch']`), which the process running a request cannot read. So it is also stamped in `data/temp/assistant_watch_<user id>`, beside the column's open stamp.
- Written when the switch is turned on (`ws_talk_screen_view_keep_switch($on, $user_id)`), refreshed by the column's open, send and attach (`ws_ai_screen_keep()`) and every sync while on; taken away, with the last look's text, when it is turned off. Holds 60 s without a refresh (`WS_AI_SCREEN_WATCH_TTL`).
- The column is open by `pg_assistant_panel_open_for()`; both questions together are `ws_ai_screen_reach($user_id)`, the one place a road to a screen asks.

## How does the look get its text?
- The look writes an ask to `data/temp/assistant_look_<user id>` and waits up to 15 s (`WS_AI_SCREEN_WAIT`), reading the file every 250 ms.
- `assistant_talk_sync` answers `look: true` while an ask waits (30 s, `WS_AI_SCREEN_ASK_TTL`) and the switch is on in that session (`ws_ai_screen_sync()`).
- The talk holder (`pg_assistant_talk.js`) then syncs again at once with `look`, what `opts.look` gives (`{text, form}`, `pgAssistantWatch.read()` and the fields of `pgAssistantFill.form()`). The server cleans it as a line's text (`ws_talk_screen_view_clean()`) and writes it to the ask; the fields go to the request's work file (`ws_ai_fill_look_keep()`), so `fill_screen` reaches those of the newest look (`assistant-screen-fill.md`).
- With the talk open in two tabs the one in front answers; one behind waits two rounds (`looksNow()`).
- The tool answers the text as the `screen_view` data block with a sentence saying it is data; the route answers `seen`, `text`, `why` and `fields` (`assistant-screen-fill-claude.md`).
- With "Also as a picture" on, the sync also carries `look_picture`; the frame is kept for the request that looked and shown to Pinegrap AI with the next turn (`assistant-screen-picture.md`). Claude's route answers text only.

## What is left out?
- On the Workspace the look brings the text and the picture, no fields to fill (`assistant-screen-workspace.md`). A sandbox needs `PHP_CLI_SERVER_WORKERS`: with one worker the sync waits behind the look, which then ends "late".
- The Studio answers a look itself (`assistant-screen-studio.md`).
- No schema; files only.

## Tests?
- `tests/assistant_screen_look_test.php`.

Related: assistant-screen-view.md, assistant-screen-fill.md, assistant-screen-fill-claude.md, assistant-screen-picture.md, assistant-screen-block.md, assistant-screen-question.md, ui/assistant-panel.md, plans/pinegrap-ai-claude-parity-steps-3.md
