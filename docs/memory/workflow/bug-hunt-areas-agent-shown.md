---
name: bug-hunt-areas-agent-shown
description: Bug hunt of how registry agents are shown (2026-12-08, #14319): the waking line, the <@app:N> tag, the @ picker, own-message edits; three fixes, what read clean, what is left
---

## Which area was it?
- "How agents are shown" (slug `agent-shown`): `includes/workspace/agent_shown.php`, its tests (`tests/workspace_agent_shown_test.php`), and the `workspace.js` side it feeds (`claudeStateLine()`, `claudeStates()`, `claudeWaiting()`, `sameSender()`, the @ picker's app entries). `agents.php` read only. PR #14319.

## What was fixed?
- A message re-asked after the agent:<id> shape came in showed two lines for one agent: its older `app:<id>` request and the newer `agent:<id>` one. `ws_agent_requests_by_message()` groups by `ws_agent_request_line_value()`, so one line, the newest, at the agent's first spot.
- The agent's Activity list said "The agent could not do it" for an open or failed `app:<id>` request (the #9594 symptom, there): `ws_agent_request_state()` reads its value through `ws_agent_request_state_value()`, on a message only, as a proposal carries `app:<api app id>` on none.
- An application two agents work through (an app agent and a model agent, or two older app agents) read its `<@app:N>` tag as the first handle in alphabetical order, not the agent its key resolves to: `ws_agent_tags_of()` takes the app agent first, then id order (`workspace/agent-shown.md`).

## What was read and found clean?
- `ws_agent_request_label()` for every status, held doors and `no_answer`; `ws_agent_request_replied()` with an approval agent; the progress note check, state and clear; `ws_agent_assistants()` (`delegate` false); `ws_agent_picker_entries()` and the briefs; `ws_api_agent_own_app()` with `ws_message_is_own()` in `workspace.messages.update` / `.delete` (a device key or a model agent's application goes by the person's own words).
- JS: the "since HH:MM" split also reads the Turkish "başlangıç 14:05" and German "seit 14:05"; `sameSender()` keeps two applications apart; the picker's agent entries match on handle or name.

## What is left?
- `ws_agent_avatar_url()` passes `ws_agents.avatar` through unchecked while the card and the channel's agent list keep only `https://` or a site path; no product screen writes the column today (only its default ''), so nothing a user meets. Left as it is.
- The @ picker names a shared application by the agent the channel allows, the tag by the agent its key resolves to: when a channel allows only the model agent of a shared application, the pick reads `@model` and the sent tag the app agent's handle. Sharing is refused for two app agents on save; a model agent's application is not checked against them. Not changed: whether a model agent may take an app agent's application is a product question.
