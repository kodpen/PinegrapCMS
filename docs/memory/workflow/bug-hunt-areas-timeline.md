---
name: bug-hunt-areas-timeline
description: Bug hunt of the Decision Timeline (timeline.php, workspace_timeline.php, startTimeline(), GET /workspace/decisions), 2026-12-08: one fault fixed, what read clean, what was left and why
---

## What was looked at?
- `includes/workspace/timeline.php` whole: the readable channels, the filters, the WHERE, the page and its cursor, the counts, the private channels left out for staff, the proposed changes, the day label, the items and the page answer.
- `workspace_timeline.php`, `startTimeline()` in `assets/js/workspace.js` (the bar, the side card, the hidden box, the item, paging and the serial guard), and `ws_api_decisions_list()` with `ws_api_decision_present()` and the route in `includes/workspace/api.php`.
- Compared with `ws_can_read_channel()`, `ws_channel_decisions()` (the Decisions tab), `ws_message_mark_check()` and the thread copy (`ws_thread_copy_sync()`).
- Tests: `tests/workspace_timeline_test.php` (new), `workspace_task_filters_test.php`, `workspace_agent_channel_test.php`.

## What was fixed?
- A record change an MCP server's agent proposed showed on the Decision Timeline (and the Today card's decisions) as "On Claude's proposal": `ws_timeline_claude_changes()` named only applications, and the screen falls back to Claude's words for any other agent.
- The fix: it now reads `ws_ai_requests.mcp_server_id` and names the proposer by `ws_timeline_proposer_key()` (pure: `mcp:<id>`, `mcp`, an application's key, '' for Claude and Pinegrap AI) and `ws_timeline_proposer_name()` (`ws_assistant_name()`, the server's alias; "MCP server" when no server was kept). GET /workspace/decisions already gave `agent` = `mcp`.

## What was left, and why?
- The decision's own words still say "on Claude's proposal" for an MCP agent's change: `ws_ai_voice()` writes them when the change is applied, outside this area and in many senders.
- Decisions of an earlier version of a cleared conversation stay on the timeline: a decision is the channel's record, as on the Decisions tab, and its link opens that version.
- The private-channel count for staff ignores the person and the search on purpose (they would tell what the decisions say), and counts notes when Notes too is on.

## What read clean?
- Readability matches `ws_can_read_channel()` (public, member, staff inspection; no discussion, mailbox or direct message; a discussion's decision reaches the channel as its copy). Guest and e-mail messages cannot be marked (`ws_message_mark_check()`), so no outside text reaches the list.
- The cursor (moment, id) and the ORDER BY agree; dates given the wrong way round are swapped; the API validates from, to, cursor and limit; Claude's key reads only the channels Claude may be asked in; the serial guard drops old answers on the screen.
