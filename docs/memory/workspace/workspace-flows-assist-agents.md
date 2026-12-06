---
name: workspace-flows-assist-agents
description: App agents (agent:<id>) and agent-mode MCP servers (mcp:<server id>) as the assistant of the "Complete with an assistant" box: their lines, the tier cap, the hand-over, the MCP answer's changes
---

## Where is it?
- `includes/workspace/assist_agents.php`, loaded after `assist_claude.php`; tests `tests/workspace_assist_agents_test.php`. AB23, on AB22's pattern (`workspace-flows-assist-claude.md`).

## Which agents does the box offer?
- `ws_step_assist_assistants()` adds `ws_assist_agents_offered()` after Claude: each active app agent allowed in a channel the person may write in (`ws_step_agent_form_list()`), and each MCP server in agent mode with no `ws_mcp_agent_problem()`.
- An app agent's line: `@handle`, end text "tier N · on" or "tier N · asleep" (its highest tier in those channels). An MCP agent's: the server's name (its alias without one), "agent mode". Each carries `group` ("App agents", "MCP agents"); the canvas puts them under an `optgroup` of that name.
- Asleep (`ws_assist_agent_state()`): a poll agent unseen for `WS_AGENT_NOT_SEEN_AFTER` or never, a push agent whose door answered an error last. It may still be chosen: the job waits in its queue. The reason (`why`) shows under the select.

## Which channel may it report in?
- `ws_step_assist_channel_allowed()`: an app agent where `ws_agent_reach_row()` finds its row; an MCP agent where `ws_ai_channel_allowed()` and the server may be asked there.

## What may an agent's job do?
- The gate (`ws_assist_gate()`) reads the kinds through `ws_assist_agents_readable()`: an app agent's application's read scopes (`ws_assist_claude_readable($viewer, $app_id)`), an MCP agent the actor's kinds (it is sent records, it reaches none).
- `ws_assist_agents_cap()` wraps the gate's answer: an app agent's `apply` becomes `propose` when its tier in the report channel (`ws_assist_agent_tier()`) is below the change's tier. The lower of tier and the box's permission, also at "Apply" on close and apply-at-once.
- A request not taken up in the job's time leaves the job unfinished, as Claude's (`ws_assist_agents_wakes_later()` in `ws_assist_recheck()`).

## How does an app agent get the job?
- The request is written with `agent = 'agent:<id>'`, so it is in the agent's queue. `ws_ai_kick()` calls `ws_assist_agents_kick()`: a push door is knocked once per new job request (`sent_at` marks it); failed knocks are retried by `ws_agent_knocks_retry()`.
- `GET /workspace/agent-requests/{id}/brief` answers `ws_assist_agent_brief()`: `ws_assist_claude_brief($row, $as)` with the agent's application (token, reads) and its own routes.
- Claim refuses 409 `closed` for an ended job and logs the reads (`ws_assist_claude_claimed()`); answer (`ws_assist_agent_api_answer()`) takes words only; fail (`ws_assist_agent_api_fail()`) shows the reason on the card, nothing in the channel.
- Its card is written through the agent's application via its owner, else the actor (`ws_assist_agents_card_writer()`).

## How does an MCP agent get the job?
- `ws_assist_agents_kick()` claims one queued `mcp:` job request a call; `ws_assist_mcp_run()` sends the preamble (`ws_ai_agent_preamble()`) around `ws_assist_mcp_handover_text()` to the server's agent tool, logged in `ws_mcp_calls`.
- A tool whose calls wait for approval, an answer given as a task, or an error fails the request.
- The answer is read by `ws_assist_mcp_answer_split()`: its words, and the changes of a closing ```json {"changes": [...]} block. `ws_assist_mcp_store()` checks them as proposals, leaves out those the gate refuses (a `refused` log line) and holds the job's limit; `ws_assist_claude_answer($row, $text, false)` then logs, items and applies them.
- Its card is written in the actor's name with no application, as the MCP agent's answers are.

## What was not tried?
- No sandbox run of a live app agent or MCP server taking a job in AB23 (no screen beside the box's select).

Related: docs/memory/workspace/workspace-flows-assist-claude.md, docs/memory/workspace/agent-registry.md
