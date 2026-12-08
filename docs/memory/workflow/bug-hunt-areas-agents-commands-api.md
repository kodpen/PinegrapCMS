---
name: bug-hunt-areas-agents-commands-api
description: Bug hunt of 2026-12-08 on a channel's agents and the commands registry in the external API and MCP (api_agents.php, api_commands.php): what was read, the three faults fixed, what was left and why
---

## What did the hunt read?
- `includes/workspace/api_agents.php`: the list with `addable`, the agent card route, add or change (`set`), remove (DELETE and the POST twin), the channel wake route (/wake @agent from a device session).
- `includes/workspace/api_commands.php`: the registry list, an application's register, delete and answer, and the run route with its dry run.
- Read beside them, not changed: `agents.php` (the checks and the writer), `agent_card.php`, `agent_wake.php`, `channel_agents_panel.php` (the panel's twin of every route), `commands.php`, `app_commands.php`, the router's datetime parameter.

## What was fixed?
- The agent card over the API (`GET /workspace/channels/{id}/agents/{agent_id}`, MCP `workspace_channels_agents_card`) had no `duty`, `context` or `feedback`: `ws_api_agent_card_present()` keeps only the declared fields, and the card gained them after the route. Declared now (`context` as `object?`); the test's fixture carries them (`api/workspace-channel-agents-api-reads.md`).
- The answer of `POST /workspace/channels/{id}/agents` presented the saved row without the agent's request counts: `waiting` was always 0 and a working or waiting agent read `idle`. It counts them as the list does.
- The `tier` field's OpenAPI text said only the channel's owner changes it; a manager of the channel does (`ws_can_manage_channel()`, `workspace/channel-agent-rights.md`).
- Tests: `tests/workspace_channel_agents_api_test.php`.

## What was read clean?
- Who may add, change or remove, the private channel's manager-only add, Claude refused before the rehearsal, the dry runs stopping after every check, the wake route's person-only gate and its exactly-one-of rule.
- The commands list (`ws_commands($viewer, true)`), the register and delete refusals and the run route's order (`workspace/workspace-command-api.md`).

## What was left, and why?
- `ws_channel_agent_error_text('tier_forbidden')` in `agents.php` still says "Only the owner of the channel can change an agent's tier." It is shown only to a non-manager, so the words are narrow rather than wrong; `agents.php` was read-only for this hunt.
- With no application on the call, `ws_api_command_app_id()` gives 0 and `ws_app_commands_rows(0)` reads every application's commands. Not reachable today: a key and an OAuth connection always set the application, and a devices session is refused first.
- The commands list names an agent's command without the channels it works in (`agent_channels` is not in `WorkspaceCommand`): the memory describes the list without a channel; adding a field is a contract change, not a fault.
