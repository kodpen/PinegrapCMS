---
name: bug-hunt-areas-workspace-mcp-agent
description: The bug hunt of a Workspace MCP server used as an agent (includes/workspace/mcp_agent.php, PR of 2026-12-05): the typed-mention fault fixed in its answer, what was read clean, what was left
---

## Which area was it?
- `includes/workspace/mcp_agent.php`: an MCP server asked by its alias in a channel or on a task: the chosen tool (`ws_mcp_agent_tool()`), the queued request (`ws_mcp_agent_after_send()`), the run and its approval, background tasks (`ws_mcp_agent_poll()`), the watchdog and the answer posted under the message. No earlier hunt read it. `mcp.php` was another hunt's and was not changed.

## What was fixed?
- An agent's answer could notify the site's people. It is posted in the asker's name through `ws_message_send()`, whose check turns a typed `@username` into `<@user:N>`, an agent's `@handle` into `<@app:N>`, and whose `@everyone` / `@herkes` rings the room.
- `ws_mcp_agent_neutral()` changed only the bracket of a written tag, so the other service's words "@erdal please check" mentioned Erdal, and a long answer full of typed names grew past `WS_MESSAGE_MAX` once they became tags, so the send was refused and the request failed.
- Now `ws_mcp_agent_neutral()` also puts a word joiner (U+2060) after every `@` that starts a name and is not inside a word (an e-mail address stays), before the cut, so the joiners count in the room. The answer reads the same on screen. Tests: `tests/workspace_mcp_agent_test.php`; two assertions of `tests/workspace_mcp_test.php` now expect the joiner.

## What was read and found clean?
- Choosing the tool: the one text argument, the conversation argument, a tool turned off or no longer listed, a writing tool on an OAuth server waiting for approval; the settings save refusing a tool that cannot take messages.
- The queue: the per-person limit counts requests waiting for approval, channels where Pinegrap AI may not be asked refuse with a system line (not in a followed discussion), claims are made by status so two screens never send one request, edit holds are honoured.
- The run and approval: context checked again at every step, only the asker's own account for an approved call, a 401 gives the proposal back, a stop while the call was on its way cancels the server's task.
- Background tasks: poll interval bounds, retry on 0/429/5xx, a task asking for input stopped, the one-day limit; the watchdog's stale, queued-for-a-day and task-limit sweeps.
- The conversation an agent keeps is carried only for the same person on an OAuth server; the replied answer is quoted without its head line.

## What was left, and why?
- The head line "@alias answered through `tool`:" goes through the same mention check: an alias equal to a team member's username or an agent's handle would become a tag. Not seen in practice; left because search and the API read that line as written.
- An edit that adds the alias to a reply already sent to the same agent (asked by answering its answer) queues a second request for the message. Rare; the edit path is in `messages.php`.
- An MCP agent's background task runs on with the words of before after an edit (stated in `workspace/agent-edit-hold.md`).
