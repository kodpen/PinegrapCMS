---
name: agent-instructions-make-lines
description: The "What you make in a channel" part of an application agent's instructions: canvas, live page, agent question and voice message, read from the one list of the channel's tools
---

## What does the part say?
- `ws_agent_instructions_make_lines()` (`includes/workspace/agent_instructions.php`), after the note lines and before the people lines: when a request needs more than words, the agent makes it itself, under the request's `message.id` (`parent_id` or `reply_to`), in the request's `channel.id` only (in a discussion, the discussion). Making it is done, not proposed; the answer points at it.
- A record change (a task, an order, a file, a flow, a page's design) stays a proposal a person decides (`agent-risk-tiers.md`).

## Where do the tool lines come from?
- Each tool's `agents` lines in `ws_channel_tools()` (`includes/workspace/channel_tools.php`), joined by `ws_channel_tools_agents_lines()`: a canvas (guide, draw, read, edit), a live page, an agent question, a voice message. The agents' file names none of these routes itself; a new tool is added to the list.
- Every tool of the list is now given to the agents: no `not_for['agents']` reason is left.

## Is the agent held to the request by the server?
- No: `ws_api_claude_write_hold()` holds only Claude's own key. An application agent is held by the text; its key reaches the routes its scopes allow.

## Which tests?
- tests/workspace_channel_tool_list_test.php (`test_ws_channel_tool_list_in_agents_text`, `test_ws_channel_tool_list_agents_given_all`), tests/workspace_agent_instructions_test.php (the part's place in order).
