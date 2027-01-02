---
name: workspace-flows-assist-agents-mcp
description: An MCP server in agent mode (mcp:<server id>) as the assistant of the "Complete with an assistant" box: one request with the preamble, the answer's words and json changes read as the job's
---

## How is the job sent?
- `ws_assist_agents_kick()` claims one queued `mcp:` job request a call; `ws_assist_mcp_run()` sends the preamble (`ws_ai_agent_preamble()`) around `ws_assist_mcp_handover_text()` to the server's agent tool, logged in `ws_mcp_calls`.
- A tool whose calls wait for approval, an answer given as a task, or an error fails the request.
- The answer is read by `ws_assist_mcp_answer_split()`: its words, and the changes of a closing ```json {"changes": [...]} block. `ws_assist_mcp_store()` checks them as proposals, leaves out those the gate refuses (a `refused` log line) and holds the job's limit; what it returns writes them in the transaction that closes the request (`ws_assist_claude_answer()`), and its finish logs, items and applies them.
- Before (#24410) they were stored ahead of the answer and counted as logged: they stood on the card with no item and no line, and none was applied where the box applies.
- The server is not asked again: an answer that could not be written fails the request ("The message could not be saved.").
- Its card is written in the actor's name with no application, as the MCP agent's answers are.
- It has no tier (no channel-agent row): the box's permission alone decides what it may apply; it reads only the records the hand-over sends.

Related: docs/memory/workspace/workspace-flows-assist-agents.md
