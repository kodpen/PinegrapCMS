---
name: agent-security-test-card
description: The "Security test" part of an application agent's drawer: what it says in each state, its panel actions and who may use them, how it follows a run, its start at a new agent's first save
---

## Where is it?
- Site Settings › Assistants and agents › an application agent's drawer, after the door's state sentence and before "Requests". A model assistant keeps its "Ability test" (`model-assistant-test.md`).
- `includes/workspace/agent_security_test_card.php`: `ws_agent_test_card()`, `ws_agent_test_card_says()`, `ws_agent_test_action()`, `ws_agent_test_begin()`. The markup is `ws_model_test_card_html()` and the script `ws_model_test_card_script()` of `model_test_card.php`, one source for both cards: a change of the look is made there.

## What does it say?
- Mark: "Passed", "Did not pass", none before a result, while a test runs, or when the result no longer holds (another application, key or secret: "The application's key changed since the test.", and no ticks).
- While it runs every job not judged has a spinner; "Waiting for the agent" stands under the one request that was sent and not claimed, not under those not sent yet; for an agent switched off meanwhile it says "The agent is switched off and cannot take the request." and no door is knocked. The one button is "Stop".
- A run that ended early with a failed job says "Did not pass" and "Not answered" under each job it did not reach, after "Stop" too (`decisions-made-product-425.md`); a job claimed and never closed is failed and says "The agent took the request and did not answer it." One with nothing failed stores nothing: with an earlier result the card keeps its mark, its "Tested with … on …" and says that the agent did not answer the new test.
- Calls the agent made on this site during the test: one line, route and status.

## Who may use it?
- `ws_agent_test_start`, `_look`, `_stop` (`includes/panel/workspace.php`, in the list of `includes/panel/actions.php`): the panel's token, then the administrator's right anew at every call, as for editing an agent. The engine's own functions check no right. Anyone else who may open the pane sees the card without buttons.

## How does it follow a run?
- The agent works elsewhere, so the page drives nothing: it asks `ws_agent_test_look` every five seconds while the drawer is open and the tab is in front, and stops when the run ends. Closing the drawer or the page stops no test (the model's test it does).
- A shut settings drawer keeps its box and is only `visibility: hidden`: `getClientRects()` does not tell it from an open one.

## When does it begin by itself?
- In `ws_agents_settings_write()`, for an application agent that had no row before: so also from Application Access (its form for an agent in a channel). An agent that is not active or has no application gets no run. A push door is knocked within that save, at most 10 seconds.

## What does it cost the pane?
- Nothing in queries: the part is read when the drawer first opens (`agent-test-<id>`, `ui/settings-pane-later-parts.md`). Sandbox, 4 application and 2 model agents: 88 queries before and after, 322 kB → 328 kB; the part itself 30 queries, 16 ms, beside the 32 of "Requests" (2026-12-27).

Tests: tests/workspace_agent_security_test_test.php (scenarios `cards`, `rights`, `first save` of its helper).

Related: docs/memory/workspace/agent-security-test-engine.md, docs/memory/workspace/workspace-agent-settings.md
