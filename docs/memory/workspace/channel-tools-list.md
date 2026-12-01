---
name: channel-tools-list
description: The one list of what an agent makes in a channel (ws_channel_tools()): routes, guide, assistant twins, Claude's lines; Claude's canvas, live page, agent question and voice held to its request
---

## What is the list?
- `ws_channel_tools()` in `includes/workspace/channel_tools.php`: per tool its `name`, `routes` (ids of `ws_api_routes()`), `guide` (the route read first), `assistant_tools` (names in `ws_ai_tool_names()`), `claude` (lines of the routine instructions), `agents` (lines of a channel agent's instructions) and `not_for` (who is not given it, with the reason).
- Tools now: `canvas` (guide, draw, read, edit), `page` (live page: make, read, edit), `question` (agent question: `POST /workspace/channels/{id}/polls`) and `voice`. All four are given to Claude; the assistants have all but `question` (no tool asks people; `not_for.assistants`); the channel agents none yet (`not_for.agents`).
- Claude's live page is posted under the request's message (`parent_id`); its agent question in the request's channel (a poll takes no `parent_id`). Answered, the question wakes Claude with a new request whose brief holds question and answer (`poll-agent-question.md`).
- Why: @Claude kept saying it could not draw, though the canvas route took its key: the routine's text never named the canvas (#12599).

## How does Claude's text use it?
- `ws_claude_routine_text()` puts `ws_channel_tools_claude_lines()` into its Rules and names `ws_channel_tools_claude_names()` ("a canvas, a live page, an agent question and a voice message") in the "Write only through" rule. No tool line is written in `claude.php` itself.
- The instructions version is a hash of the text (`ws_claude_instructions_version()`), so a changed list makes running routines read the text again (409 `instructions_outdated`).
- Claude's answer route holds back no "I did it" answer (unlike `ws_ai_finish_answer()` for the assistants), so a drawn canvas needs no exception there.

## How is Claude held to its request?
- `ws_api_claude_write_hold($channel, $parent_id, $field)` (api_claude.php), only for Claude's own key (`ws_api_is_claude()`): a `running` request with `message_id > 0` in that channel or discussion, not one an asker's own session holds (`claimed_device_id = 0`); else 403 forbidden. When the write answers a message it must be one of those requests' (422 on `parent_id` / `reply_to`). Pure rule: `ws_claude_write_hold_rule()`.
- Called from `ws_api_canvas_agent()` (every canvas and live page route of Claude, channel only), `ws_api_canvases_create()` and `ws_api_pages_create()` (with `parent_id`), `ws_api_messages_voice()` (with `reply_to`), and `ws_api_polls_create()`, `_withdraw()`, `_again()` (channel only), before the dry-run stop.
- The daily summary (message 0) holds nothing: it is answered with text only.

## Tests?
- `tests/workspace_channel_tool_list_test.php`: routes declared, guide among them, given-or-said-why for Claude, agents and assistants, assistant tool names, Claude's text and write rule, the hold rule and its wiring. Not tried with a live routine.
