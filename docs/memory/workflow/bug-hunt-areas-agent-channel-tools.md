---
name: bug-hunt-areas-agent-channel-tools
description: The bug hunt in the agent channel's tools (plan agents-channel-tools CT1-CT4), 2026-12-01: the fault fixed, the screen check, what was read clean
---

## Which area was it?
- The one list of the channel's tools (`includes/workspace/channel_tools.php`), Claude's write hold (`ws_api_claude_write_hold()` in `api_claude.php` and its calls in the canvas, live page, poll and voice routes), the canvas and live page agent check (`ws_api_canvas_agent()`),.
- Also: the agent question and its wake (`agent_question.php`), the agents' "What you make" lines, the agent card, the @ picker, Right or Wrong marks. Earlier hunts of the queue and wakes (`bug-hunt-areas-agent-requests.md`) were not redone.

## What was fixed?
- An application agent woken in a discussion through the channel the discussion is about (no agent row of the discussion's own) got 403 "A canvas is drawn here only by an agent of the channel." on every canvas and live page route, though its instructions tell it to post them under the request's message there.
- `ws_api_canvas_agent()` now reads `ws_agent_reach_rows()`, the rows its request was made from (`ws_channel_tools_agent_of()`, `tests/workspace_channel_tool_list_test.php`). A paused agent is refused there now too.

## What did the screen check show?
- Sandbox, an agent channel with a registry agent, its answered request and the Right or Wrong line, at 1,440 and 390 px, light and dark: the agent card from the message name, the @ picker (Everyone, Claude, Pinegrap AI, the agent, people), the Wrong reason box, Claude's settings row with its "Claude also makes" line. No shift, overlap or broken part seen.

## What was read and found clean?
- Claude's hold: a running request in the channel with `claimed_device_id = 0`; a canvas, page or voice message only under that request's message (a voice message without `reply_to` is refused, as meant); every hold before the dry-run stop.
- The agent question: flag from the writing application only, settled by a conditional update, the asked people filtered to readers before the owners stand in, the wake through Claude's and Pinegrap AI's own queues outside the per-person limit, the brief of all three (`ws_agent_brief()`, `ws_ai_briefing()` for Claude's brief route) carrying question and answer.
- The tool list: routes declared, labels translated, Claude's text version a hash of its text, the agents' text versioned the same way.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/channel-tools-list.md
