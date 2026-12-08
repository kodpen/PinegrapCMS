---
name: bug-hunt-areas-agent-channel-seen
description: Bug hunt of the agent channel switch and a channel's agents in "Who has seen it" (2026-12-08): two drawer faults fixed, the switch and the decisions filter read clean
---

## What was read?
- `includes/workspace/agent_channel.php` (switch, command parse, filter, scope, decision ids and names), its callers in `actions.php` (New channel form, Channel settings, Decisions tab), `api_resources.php` (channel create and update, `GET /workspace/decisions`), `timeline.php` (decisions screen, staff hidden count) and `home.php`.
- `includes/workspace/message_seen_agents.php`, `ws_message_seen_by()` in `messages.php`, `seenByParts()` in `workspace.js`, and the request keys (`ws_agent_request_value()`, the `claude` default of `ws_ai_requests.agent`).

## What was fixed?
- A message in a discussion: the "Who has seen it" drawer left out the channel's agents that reach the discussion by name (`ws_agent_reach_rows()`), so an agent asked and answering there was never listed. Now `ws_message_seen_agents_reach()` (pure) adds the channel's allowed rows for agents with no row of the discussion's own, none from an archived channel.
- Two agents writing through one application (model agents may share one; app agents may not, `workspace/app-agent-own-application.md`): one's answer or reaction under the message marked the other as seen too. `ws_message_seen_agents_sort()` now counts such a mark only for an agent whose application is its own; shared ones go by their requests.
- Tests: `test_workspace_message_seen_agents_discussion_reach`, `test_workspace_message_seen_agents_shared_application` in `tests/workspace_message_seen_agents_test.php`.

## What was read clean?
- The switch: manager only, discussion refused, no line when unchanged, the command's Turkish words folded (`ws_command_fold()`), the API's 503/422 before the dry run, the form's switch shown only when the column exists.
- The decisions filter: the dashboard and the screen leave agent channels out, `agent_channels=include|only` and a named channel bring them back, the staff hidden count follows the same mode, the Decisions tab's `scope=agents` reads only channels the reader may read.

## What was left, and why?
- A message written by one of several agents sharing an application leaves all of them out of the drawer: the message names the application, not the agent, so the writer cannot be told apart without a column (a schema question, not asked for one rare case).
