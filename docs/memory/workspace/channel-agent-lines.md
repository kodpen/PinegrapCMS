---
name: channel-agent-lines
description: The system lines an agent's change writes into a channel: added, how it wakes, removed, deleted; which channels take them; what writes nothing (#15840)
---

## Which lines does an agent's change write?
- Added: "{actor} added the agent @handle to this channel: {how it wakes}."; removed: "{actor} removed the agent @handle from this channel." A discussion says "to this discussion" / "from this discussion" (the line's `$kind`).
- How it wakes changed (the wake rule, the prefix under the prefix rule, or the `allowed` switch): "{actor} changed how @handle wakes here: {how it wakes}."
- The agent deleted in Site Settings: "The agent @handle was deleted and no longer answers here.", in each channel it answered in, written before its rows go. Claude's row is never deleted, so it writes none.
- {how it wakes} is `ws_channel_agent_wake_words()`, the words of the agent's row ("wakes when mentioned").
- Owner (2026-12-16): what changes a channel or who is in it writes a line (`workflow/decisions-made-workspace-72.md`).

## Where is it written?
- In `ws_channel_agent_save()`, `ws_channel_agent_remove($viewer, $channel_id, $agent_id)` and `ws_agent_delete()` (`includes/workspace/agents.php`), never in a caller: the panel, the API routes and the app agent setup page meet the same lines.
- The words: `ws_channel_agent_line($event, $actor_id, $handle, $row, $kind)` (pure); the check of what changed: `ws_channel_agent_wake_changed($before, $after)` (pure).
- The agent is named as @handle, not as a tag: a line outlives the agent, whatever its application becomes.

## What writes nothing?
- A save that changes only the tier, the loop guard, or a prefix left under another rule: they do not change what the people of the channel meet. A remove of an agent that was not there.
- `ws_channel_agent_line_due()`: an archived channel, a direct conversation, a talk with an assistant and a mailbox's own room get no line; a public or private channel and a discussion do.
- A line is quiet, as every channel event line (`channel-event-lines-rule.md`). Test: `tests/workspace_channel_agent_lines_test.php`.

Related: docs/memory/workspace/channel-event-lines-rule.md, docs/memory/workspace/channel-agent-rights.md
