---
name: workspace-mcp-agent-conversation
description: How a Workspace MCP agent keeps its conversation: which argument of its tool counts as a text (anyOf / oneOf too), and what the channel says when its time runs out
---

## Why did an agent forget what was said a message ago?
- Symptom: every answer of an outside MCP agent opened a new conversation on its side. Its server wrote the optional `thread_id` as `anyOf` of a text and nothing (`Optional[str]` in the common Python server libraries).
- `ws_mcp_agent_takes_text()` read only `type`, so `ws_mcp_agent_conversation_argument()` found none. Fixed in PR #24247; the fault is in 2026.4.10 too.

## What counts as an argument that takes any text?
- `type` `string`, or a list of `string` and `null`; without a `type`, `anyOf` / `oneOf` whose choices are such texts and `null`, one choice inside another up to `WS_MCP_AGENT_SCHEMA_DEPTH`.
- `oneOf` with two texts does not: a value that fits both fits none.
- `enum`, `const` or `format`, on the argument or on any choice, does not (architect, 2027-01-01).
- Left out on purpose: a number beside the text (as a `type` list of both), `$ref` and `allOf` (usually a fixed list or an object behind them; they are not followed), `anyOf` and `oneOf` together.
- A malformed schema is no text and raises no notice.

## Does the message still go into the same argument?
- Yes: `ws_mcp_agent_text_named()` takes an argument that is a text by its `type` before one written as a choice, whatever their names. An optional `prompt` of type text keeps the message though `message` is an `anyOf`. The conversation argument is chosen the same way.
- A tool whose only text was written as a choice can now be chosen under "Who answers @alias".

## What does the channel say when the agent's time runs out?
- "@alias did not answer in time. It may still be working on this: look on its own side before you ask again." (`ws_mcp_agent_late_text()`), from the call, from a call its asker approved, and from the watchdog.
- Only when the call was sent: `late` of `pg_mcp_client_call_tool()` (`api/api-mcp-client.md`). A refused connection, a connection not made in time or a handshake without an answer still says "could not be reached", as the agent was never asked.
- The time itself is not a server's setting: that needs a column, the owner's decision (architect, 2027-01-01).

## Where is the sentence not used?
- A flow's job given to an MCP agent (`assist_agents.php`), Pinegrap AI's approved call (`mcp_ask.php`) and a tool run by a form (`mcp_form.php`) still say "could not be reached: The MCP server took too long to answer."

## How is it checked?
- `tests/workspace_mcp_agent_test.php`. On a sandbox, a small MCP server on a public address put on the loopback of the sandbox's own network (`ip addr add`), `API_WEBHOOK_ALLOW_HTTP` and `no_proxy` set in the script.

Related: docs/memory/workspace/workspace-mcp-agent-hunt.md, docs/memory/api/api-mcp-client.md
