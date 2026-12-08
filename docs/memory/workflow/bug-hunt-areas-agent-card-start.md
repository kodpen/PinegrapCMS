---
name: bug-hunt-areas-agent-card-start
description: Bug hunt of the agent card, an app agent's start text and the AI agent tab with "Agent in a channel" (2026-12-08): one fix, what read clean, what is left and why
---

## Which area was it?
- What a channel shows about a registry agent (state dot, waiting requests, usage mark, the card on its name), the start text on the Agents card and on the AI agent tab, and the tab with the "Agent in a channel" starting point.
- Code: `includes/workspace/agent_card.php`, `agent_start_text.php`, `agent_app_setup.php`, `includes/api/app_agent_view.php`, the card in `workspace.js`; tests `workspace_agent_card*_test.php`, `workspace_agent_start_text_test.php`, `workspace_agent_app_setup_test.php`, `api_app_agent_view_test.php`.

## What was fixed?
- In a discussion's panel the card's Mention wrote `@handle` into the channel's composer behind it, and "Last answer here" looked for the discussion's message in the channel (it reopened the channel at a message that is not there). Both now act in the panel the card was opened for: `agentCardView(main, channel)` (pure, `tests/workspace_agent_card_js_test.php`) gives the discussion's view when the card's channel is the discussion open there (`agent-card-behaviour.md`).

## What was read and found clean?
- The state order and words, the request counts and the 90% mark, the windows and context, the avatar address check, the reader's channels, the card's refusal and cache, the scroll and tap closing.
- The start text: route, field names (`text`, `instructions_version`) and the three ways to sign in match `includes/api/auth.php` and `api_agent_instructions.php`; it holds no credential.
- The tab: rights and refusals, the fields laid over the agent's own (duty, schedule, status, context size and door secret stay), a second save writing nothing, the channel diff (only offered channels; a row with `allowed = 0` is made allowed by a tick), a refused save showing what was typed, Return pressing the tab's button.

## What is left, and why?
- Today's answered and failed counts read requests made since yesterday's start only (`ws_agent_request_counts()`, kept for the index `idx_agent`): a request claimed late and closed two days after it was made is not counted on the card. Widening it reads every closed request of the agent on each channel open; not changed.
- An agent whose status is `off` shows "Paused" on the card and its dot, while the Agents card says "Off": the one state map (`agent-state-marks.md`) has no off state; a wording question, not changed.
- The card's Channels row lists every allowed row the reader may read, an archived channel and a discussion with its own row included; not changed.
