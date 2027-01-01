---
name: workspace-mcp-agent-conversation
description: How a Workspace MCP agent keeps its conversation: which argument of its tool counts as a text (anyOf / oneOf too), and what the channel says when its time runs out
---

## Why did an agent forget what was said a message ago?
- Its server wrote an optional `thread_id` as `anyOf` of a text and nothing, as common Python server libraries do. `ws_mcp_agent_takes_text()` read only `type`, so no conversation argument was found and every answer opened a new conversation.
