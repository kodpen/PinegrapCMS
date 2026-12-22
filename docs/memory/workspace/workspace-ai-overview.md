---
name: workspace-ai-overview
description: Start file of the workspace-ai-* cluster: Pinegrap AI in the Workspace (tool loop, agent-reach reading tools, Rewrite with AI, timeouts, token counter), which file holds each
---

## What is the cluster about?
- Pinegrap AI answering in the Workspace: a person asks it in a channel, a discussion, on a task or a note; `ws_ai_step()` in `includes/workspace/ai.php` runs the model's turns with the tools of `ws_ai_tool_names()`. Model assistants added to a channel run the same loop with the same list.
- Beside it: "Rewrite with AI" in the composer and the licence's token counter; a used-up allowance (`workspace-ai-allowance-refusal.md`) and the asker's mention on a channel answer (`workspace-ai-answer-mention.md`).

## What binds every part?
- A tool answers only what the person who asked may read, checked with the function the API route uses, and in a channel `ws_ai_channel_allowed()` and `ws_ai_loop_channel_allowed()` too: a channel closed to Pinegrap AI stays closed (`workflow/decisions-made-workspace-9.md`).
- Reading tools write nothing; what people or outside senders wrote reaches the model as data (`pg_ai_data_block()`, `workspace-outside-caution.md`). A change is proposed, a person applies it.
- A new tool: named in `ws_ai_tool_names()`, offered by `ws_ai_tools()` behind its gate, put in a group of `ws_ai_tool_groups()` unless most questions need it (`workspace-ai-step-size.md`), a `case` in `ws_ai_tool_run()` that asks the gate again, `ws_ai_seen_add()` on what it read, a test of its own; never offered to an MCP server's alias or a flow's assistant job unless its file says so.

## Which file holds what?
- [[workspace-ai-reading-tools]]: the reading tools as a whole (agent-reach) and the mail tools (AR1).
- [[workspace-ai-read-report]]: `read_report` (AR2).
- [[workspace-ai-read-notes-rows]]: record kinds `note`, `table_row` (AR3).
- [[workspace-ai-read-site-records]]: record kinds `comment`, `campaign`, `return`, `subscription` (AR4).
- [[workspace-ai-search-messages]]: `search_messages`, search_records' filters (AR5).
- [[workspace-ai-flow-runs-waiting]]: `read_flow_runs`, `list_waiting` (AR6).
- [[workspace-ai-turn-calls]]: how one turn's tool calls are made and ordered.
- [[workspace-ai-call-timeout]]: how long one model call may take.
- [[workspace-ai-rewrite]]: "Rewrite with AI" in the composer.
- [[workspace-ai-token-counter]]: the daily token counter of the licence.
- [[workspace-ai-allowance-left]]: `read_ai_allowance`, what is left of the day (PP21).
- [[workspace-ai-step-size]]: what one step costs, the tool groups a request's words call for, load_tools.
