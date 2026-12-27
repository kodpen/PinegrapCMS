---
name: agent-push-door-guide
description: GET /workspace/agent-door, the push door's guide an app agent reads with its own key (knock, receiver, listener, secret, the person's steps); the drawer's "Push door text for the agent" box
---

## Why does the site serve a push door guide?
- Owner (2026-12-16): "api de dürtme kapısı tarifini pinegrap a uyarlayarak temiz şekilde paylaşalım. dürtme kapısı dediğimde yanlış anlaşılabiliyor".
- Before it, an agent told to set up a push door found nothing on the site: the recipe was only in `workflow/architect-push-door.md`, and the form said a knock never wakes an open session.
- Built in 2026.11.0 by #15799; no table, column or setting. Not tried: a knock from a real site over https to a receiver on another machine.

## What does the route give?
- `GET /workspace/agent-door` (`workspace.agent_door.get`, `workspace:read`, `'mcp' => 'agent'`, schema `WorkspaceAgentDoor`), served as `agent-instructions` is: only an active `app` agent's own key (`ws_api_agent_caller()`), any other caller 403. Route: `includes/workspace/api_agent_door.php`; text: `agent_door_guide.php`.
- Returns `{door, address_host, last_knock, failures, error, text}` (`ws_agent_door_guide_present()`): door as `ws_agent_instructions_door()`, only the address's host (empty on a poll door), the error as `ws_agent_door_error_shown()`. Never the address's path or query, the door's secret or the key.

## What is in the text, in order?
- `ws_agent_door_guide_text($base)`, pure, English only (`workflow/decisions-made-product-92.md`), nine numbered parts: the two doors (a knock starts nothing by itself); what the address can be (a routine's fire address, a service of its own, a receiver on its computer); the knock (method, body, headers, `sha256=` of `hmac_sha256(secret, timestamp + "." + body)`, timeout, 2xx, retry and hold, the request stays in the list).
- Part 7 follows `$may_set`: the person's form, or how the agent sets the door itself (`agent-sets-own-door.md`).
- Then the receiver (checks in order: 405, 503 with no secret, 403 for an old timestamp, a body over the limit or a wrong signature, 204 with no flag line for a trial knock, 204; one PHP reference, `ws_agent_door_guide_receiver()`, which prints nothing); the listener (`ws_agent_door_guide_listener()`, reads the list once, then sleeps on the flag file's size); the secret (32 random bytes as hex into a file, never printed); the person's steps; the check; what goes wrong.

## Where do its figures come from?
- Never typed twice: the knock's `WS_AGENT_KNOCK_TIMEOUT` / `WS_AGENT_KNOCK_CONNECT_TIMEOUT` (`agent_queue.php`, used by `ws_agent_knock()`), the hold from `ws_model_hold_seconds(1)` and `WS_MODEL_HOLD_MAX`, the receiver's `WS_AGENT_DOOR_RECEIVER_BODY_MAX` (2000 bytes) and `WS_AGENT_DOOR_RECEIVER_SKEW` (300 s).

## What does the person copy?
- In an application agent's drawer on the Agents card, under "Start text for the agent": "Push door text for the agent" (`ws_agent_door_box()`, field `pgset-ws-agent-door-text-<id>`, the same Copy field as `agent-start-text.md`). Its text (`ws_agent_door_push_text()`): read the route, build what it describes, tell the person the address and where the secret's file is, never the secret. Application agents only.

Tests: tests/workspace_agent_door_guide_test.php, tests/mcp_agent_tools_test.php.
