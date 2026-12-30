---
name: workspace-channel-agents-api-reads
description: GET /workspace/channels/{id}/agents (a discussion's rows with reach_from and following, addable, can_add) and the agent card route over the API and MCP: fields, readers, refusals (PR #9766, #15273)
---

## Which rows does GET /workspace/channels/{id}/agents list? (#15273)
- The rows the panel draws, `ws_channel_member_agent_list()` (`workspace/discussion-agents-panel.md`): a channel's own; in a discussion its own, then the channel's allowed active agents that answer there when named. The list's count equals the channel detail's `agent_count`.
- Each row adds `reach_from` (0 for an own row, else the channel's id) and `following` (the agent the discussion follows). A channel's row reads as it applies in the discussion: `wake_rule` mention, `tier` 1, `loop_guard` on. Only own rows are changed or taken out.
- The symptom it fixed: the route read `ws_channel_agents()`, the discussion's own agents only, so a team device client drew fewer agents than `agent_count` and could not draw 'Agents here' and 'Follows here'.
- `POST /workspace/channels/{id}/agents` answers its own row read the same way, so `following` holds there too.
- A client detects the change by the keys: `reach_from` on a row, `can_add` in the answer.

## What does addable on GET /workspace/channels/{id}/agents give? (PR #9766)
- Beside `data` (the channel's agents), `addable` lists the registered agents the channel does not have yet: `id`, `handle`, `name`, `status` (`active`, `paused`, `off`), never a door or a key. An `id` there is the `agent_id` `POST /workspace/channels/{id}/agents` takes; before it a client had no way to learn one.
- It is the panel's "Add to the channel" list of Channel settings: `ws_channel_agents_addable(ws_agents_list(), $in)`, shown by `ws_api_addable_agents_present()`. Claude is left out there (`claude-not-channel-agent.md`).
- Every reader of the channel gets it, as the panel's list action gives it to every reader; adding stays the set route's check. The registry not updated yet leaves it empty, the list still answers.
- `can_add` beside it is the panel's (`ws_channel_agents_can_add()`): the owner may post there and, in a private channel or a discussion of one, manages it. A client offers Add only where it is true (#15273). In a discussion an agent reached from the channel stays in `addable`, as in the panel.

## What does GET /workspace/channels/{id}/agents/{agent_id} give? (PR #9766)
- The agent card as the channel opens it on the agent's name or picture: `ws_agent_card($viewer, $channel, $agent_id, $now)`, shown by `ws_api_agent_card_present()`, which adds `channel_id` and turns a window's `resets_at` into an API time. Every other field is the panel's, words fields (`role`, `seen`, `wake`, `reported`, `state_words`, a window's `resets`, `context.words`, `feedback`, `last_message.when`) in the site's language.
- The presenter keeps only the fields `ws_api_agent_card_schema()` declares: a field added to `ws_agent_card()` is declared there too, or the API drops it. `duty`, `context` (`object?`, null without a reported context) and `feedback` (the Right or Wrong lines, empty while nothing was marked in 30 days) were dropped this way until the hunt of 2026-12-08 (#14417).
- `channels` lists only the channels the owner of the application may read (`ws_agent_reader_channels()`).
- Scope `workspace:read`, an MCP tool `workspace_channels_agents_card`. Refusals: a channel the owner may not read or an agent not in it 404 `not_found`; the registry not updated yet 503 `service_unavailable`.
- `POST /workspace/channels/{id}/agents` answers the saved row with the agent's request counts, as the list does (`waiting`, `state`).
- Tests: `tests/workspace_channel_agents_api_test.php`.
