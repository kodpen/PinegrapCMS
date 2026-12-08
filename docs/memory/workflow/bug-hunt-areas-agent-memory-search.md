---
name: bug-hunt-areas-agent-memory-search
description: Bug hunt of the agent memory search and the channel reads (2026-12-08, #14363): one fix (a poll agent's not-seen line said "last knock"), the rest read clean
---

## Which area was it?
- `agent-memory-search` of `bug-hunt-areas-10.md`: `includes/workspace/channel_memory_search.php`, `api_memory.php`, `channel_agents_panel.php`, `channel_activity.php`, `api_channel_reads.php` and their tests. PR #14363.

## What was fixed?
- Channel info's agents block said "Not seen · last knock 3 h ago" or "not knocked yet" for a poll agent, which is never knocked on: `ws_channel_member_agent()` built `seen_rest` from its `seen_at` with the push door's words. A poll agent now reads "last seen 3 h ago" / "not seen yet"; a push agent keeps its last knock (`workspace/channel-info-agents-block.md`).

## What was read and found clean?
- The memory search: the word match and its Turkish I fold, the LIKE escapes, the snippet around the first hit (Turkish letters, quoted phrases, text shorter than the window), the page and its cursor bound to the memory, `tag` and `project` narrowed in the query, the projects read and its fold and order (the same as the Memory tab's headings).
- The memory routes: the general memory's gate (Claude's key only through the agent channels it may be asked in) ahead of the write, move and delete checks; 503 before the update.
- The channel reads: detail and open items, Files (direct messages only for the person's own session, as decided in `api/api-workspace-directs.md`), Board, Activity, eras (the same count as the panel action) and the export's range and audit line.
- The Activity read: the summary and order, requests and the oldest waiting one (its message only when in this channel), the polls and approvals waiting for a person above the cleared conversation, today's decisions with answered agent questions, plan windows, the repository link hidden from a non-member of a private channel.
- The agents panel actions: who edits, adds and sets the tier, the discussion's ticked list, the member rows a discussion borrows from its channel.
- On the sandbox at 1440 px light and 390 px dark: Channel info of a channel with a poll agent seen 3 h ago, one never seen and a push agent with an error; no console error, no PHP notice.

## What is left?
- Nothing opened as an issue.
