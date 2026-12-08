---
name: agent-instructions
description: How an application agent learns its work from the site: GET /workspace/agent-instructions with its own key, the text's parts, the three doors, the version and the brief's line, the Start text box
---

## Why does the site serve the instructions?
- Owner (2026-11-15): an agent must find its way in the channels with no `CLAUDE.md`; a shipped site has no repository, memory or `tools/ws_wait.php`. A session given only the start text and the key answers a mention without being told a command.

## What does the route give?
- `GET /workspace/agent-instructions` (`workspace.agent_instructions.get`, `workspace:read`, `'mcp' => 'agent'`: a tool for the agent's own key only, `api/mcp-agent-own-tools.md`): only an active `app` agent's own key (`ws_api_agent_caller()`); any other caller 403. Returns `{handle, name, role, site, door, instructions_version, text}` (`WorkspaceAgentInstructions`). Route, handler, schema: `includes/workspace/api_agent_instructions.php`; text: `agent_instructions.php` (#9603).

## What is in the text, in order?
- `ws_agent_instructions_text($agent, $channels, $base)`, pure, English: who it is (name, `@handle`, role label, the Site API, HTTP Basic from `PINEGRAP_KEY` / `PINEGRAP_SECRET`); its allowed, unarchived channels with what wakes it (`ws_agent_instructions_wake()`; `all`, `prefix`: a person's message only) and its tier above 1 (`ws_agent_instructions_tier()`).
- Then (AA7a, #10867) the second sending form for an environment that puts a secret in only when sent word for word: the `X-Pinegrap-Key` / `X-Pinegrap-Secret` headers, or `Authorization: Bearer $PINEGRAP_TOKEN`; `-u` stays named first. Then the MCP address (`ws_agent_instructions_mcp()`) and that its own routes are tools there for its key.
- How it waits, by `ws_agent_instructions_door()`: poll; push split into routine (`ws_claude_url_valid()` accepts the address) or webhook. Poll: the list every 15 s, never under 5 s, one `curl` loop line that sleeps on an empty list or an empty read (a network failure) and stops on anything else (a request, an error body). Webhook: the call names site, handle and id; read the list on start too. Routine: one run a fire, ending when the list is done.
- Each request (claim first and its 409s, brief, the progress note for work longer than a few minutes (`agent-progress-note.md`), answer / `no_answer` + one emoji / fail, 409 edited, 403, a wake request).
- How a message is written (`ws_agent_instructions_writing_lines()`, the lines of `workspace-writing-rules.md`, then when to name an agent: `agent-brief-who-wakes.md`), where a plan or a long explanation goes (`ws_agent_instructions_note_lines()`, `agent-instructions-note-lines.md`), the never-list, reading again on another version, `pg_ai_prompt_rules('assistant')` last.
- Never the key, the secret or the door's address: only the variables' names.

- Before the never-list, the people lines (`ws_agent_instructions_people_lines()`, `person-status-agents.md`): read a person's line under "People" before naming them; someone out, sleeping, on leave or in quiet hours is asked once.

## What is the version rule?
- `instructions_version` = first 8 of `sha1(text)` (`ws_agent_instructions_version()`); it changes with the agent's channels, door, role or a release's wording. No claim is refused by it.
- Every brief (`ws_agent_brief()`) ends its tool lines with one line, `ws_agent_instructions_brief_line()`: the route and the version served now; an agent that follows another version reads the instructions again before it starts.

## What was left out?
- A waiting (long-poll) read of the queue: it would hold a PHP worker per agent on shared hosting. The instructions as an MCP resource (the route is a tool for the agent's key instead).

## Where does a person get the start text?
- The "Start text for the agent" box in an application agent's drawer on the Agents card (#9600): `agent-start-text.md`. Only the bootstrap that reads this route.
- Tests: tests/workspace_agent_instructions_test.php, tests/workspace_agent_start_text_test.php.
