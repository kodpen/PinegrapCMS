---
name: agent-doors
description: The agents' request queue: wake rules make one ws_ai_requests row per agent (agent:<id>, model:<id>), brakes, push knock and retry, agent-requests routes (A4a #8221)
---

## When does a message make an agent's request?
- `ws_message_ask_assistants()` calls `ws_agent_after_send()` (`agent_queue.php`) for a person's message; an application's or agent's words: [[agent-words-wake]].
- Each allowed `ws_channel_agents` row of an active `app` or `model` agent is matched by `ws_agent_wake_matches()`: its `@handle` as a word or its application's `<@app:N>` tag under every rule; `all` every non-empty message; `prefix` a message starting with the prefix (any case); `replies` an answer to one of the agent's own messages. Its own message never wakes it. A discussion with no own row: the channel's, by name only (`agent-discussion-reach.md`).
- One row per woken agent: `ws_ai_requests.agent` = `agent:<agent id>` or `model:<agent id>` (the registry row's id; `app:<n>` is a proposal's, #8410), status queued, the channel and message, `requested_by` the writer.
- The brakes come first (`ws_agent_brake()`): the reply chain (`ws_agent_chain()`, agent messages counted until a person's; one through an OAuth connection counts as an agent's, `agent-sessions.md`) refuses with a system line. The hour holds back agents' messages alone: they wait, a person always wakes ([[agent-wake-waits]]).
- Claude, Pinegrap AI and MCP agents keep own queues. Its commands: [[agent-commands]].

## How is a push door knocked?
- At once for an `app` agent with door `push`, never the words, 10 s timeout, to a public address only ([[agent-sets-own-door]]). `ws_agent_knock_request()` picks the form by the address (#9273):
- Webhook form: `{"event":"workspace.agent_request","site":<integration.php address>,"agent":<handle>,"request_id":N}`; with a secret `Authorization: Bearer`, `X-Pinegrap-Timestamp`, `X-Pinegrap-Signature: sha256=hmac(timestamp + "." + body)`.
- Routine form, for an address `ws_claude_url_valid()` accepts: the headers `ws_claude_fire()` sends with the secret as token, body `{"text":"site: <address> · agent: @<handle> · request: <id>"}`. Each knock starts a new session ([[agent-door-routine-trial]]).
- A 2xx clears `door_failures` and `door_error`; anything else counts a failure with `ws_agent_knock_refusal()`'s sentence (a routine's 401/403/404/429 in `ws_claude_fire()`'s words; else the status and the answer's reason, ≤120 chars), `door_last_knock` the time.
- `ws_agent_knocks_retry()` (top of `ws_ai_kick()`, so screens and the hourly job) knocks again for the newest queued request after `ws_model_hold_seconds(failures)` has passed (1 min doubling, 1 h at most). The request stays queued for a poll meanwhile.
- A poll door gets no knock: it reads the list.

- A request closed by the site, unclaimed or silent for a day: [[agent-request-closed-by-site]].

## Which routes does an app agent use?
- `api_agent_requests.php`, `'mcp' => 'agent'` (the key used as itself, `ws_api_agent_caller()`: an active `app` row whose `app_id` is the caller, no device): `GET /workspace/agent-requests` (open, or a status, or all).
- `POST …/{id}/claim` (409 already_claimed / closed; 👀 by the agent's application), `…/answer` (text under the asking message with the asker mentioned, or `no_answer`; written through `ws_assistant_writer()`; 403 when the channel row no longer allows the agent or the asker cannot write there; ✅), `…/fail` (reason told under the message when it can be). Shown as Claude's requests are (`WorkspaceClaudeRequest`).
- A model agent's request is answered by the site (`model-assistants.md`); the screen and `ws_api_assistants_carry_on()` carry it on as Pinegrap AI's (`models` in the ask's result).

## What did the live trial show? (dev, 2026-11-10)
- `@mimar` (poll door): a picked mention and a typed one each made one queued row; no knock; `/wake`'s system line woke nothing.
- Routes with the agent's own key: `agent-key-trial.md`; a real knock: `agent-door-knock-trial.md`; how an agent shows: `agent-shown.md`.
