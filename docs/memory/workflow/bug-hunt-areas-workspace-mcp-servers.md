---
name: bug-hunt-areas-workspace-mcp-servers
description: Bug hunt of Workspace MCP servers (mcp.php, 2026-12-05): card beside an agent server, conversation after a person's read, credential kept for another host; what read clean
---

## Which area was it?
- `includes/workspace/mcp.php`: adding and changing a server, reading its tools, which tools may be on with one connection for the whole site, the OAuth sign-ins (site's and a person's own), the MCP servers card and its drawers. `mcp_agent.php` was held by another hunt (#13641) and left alone; `mcp_form.php`, `mcp_ask.php` and `mcp_catalogue.php` were read only where `mcp.php` is called from them.

## What was fixed?
- Site Settings › Assistants and agents stopped with "Cannot use a scalar value as an array" (PHP 8) once a server answering on its own came before another server whose agent tool asks first; with a tool that does not ask, the rows before it fell out of the pane's five. The card's `$asks` (rows by id) was overwritten by the agent flag, now `$agent_asks`.
- After an administrator asked for a server's tools with their own account, the row kept that conversation's version with no session; the site's next call skipped the handshake and went out without a session, refused by a server that keeps sessions, until the tools were read again with the site's account. `ws_mcp_read_conversation()` (pure) keeps the site's conversation as it was.
- A credential left empty on a server's form was kept when the address moved to another host, so the token made for one service went to the new address's server. `ws_mcp_credential_kept()` (pure) keeps it only while the kind of sign-in, the host and the port stay the same; otherwise the form asks for it again.

## What read clean?
- Which tools may be on (`ws_mcp_tool_can_run()`, `ws_mcp_tools_on()`, `ws_mcp_tool_rule_for()`): a tool that writes or destroys never runs on a shared connection; `approve` counts only while the server signs in with OAuth; a rule of a tool no longer listed counts for nothing.
- The first read, declaring the "Not said" tools, the tools check shared by the form and the API, the state badge and checklist, the kept fields after a refused form (no secret), the alias checks, the header names, the OAuth registration order, removing a server (its tasks handed back), the person's connect and disconnect.

## What was left, and why?
- A tool call from a message (`ws_mcp_tool_call()` in `mcp_form.php`) prefixes an OAuth 401's text "is not connected … connects it again" with "could not be reached:"; only wording, outside this hunt's file.
- After a change of address the rules of tools with the same name are kept (`ws_mcp_rules_after_read()`, "a server read before keeps its rules"), as the card's memory says.

## How is it checked?
- `tests/workspace_mcp_servers_test.php`; `tests/workspace_mcp_test.php` still passes. No sandbox run: the faults are reached by the pure helpers and a source check of the card.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-mcp-servers-card.md, docs/memory/workspace/workspace-mcp-servers-api.md
