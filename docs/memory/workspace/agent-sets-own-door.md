---
name: agent-sets-own-door
description: POST /workspace/agent-door: an agent sets its own door with its own key after an answered trial knock; open while it holds a passed security test; every knock goes only to a public address
---

## How does an agent set its own door?
- `POST /workspace/agent-door` (`workspace.agent_door.set`, `workspace:write`, tool `workspace_agent_door_set`, #21741), the agent's own key alone: `{"door":"push","address":…,"token":…}` or `{"door":"poll"}`, which clears the address and the token. Owner (2026-12-26): every application agent may set its door itself.
- Files: `api_agent_door.php` (route), `agent_door_set.php` (body, limit, trial, save, lines; loaded by the handler), `ws_agent_door_call()` in `agent_queue.php` (the one call of a door). No table or column.

## Why does it answer 403 security_test_required?
- Owner (2026-12-26): an agent that has not passed the security test does not change its door. `ws_agent_security_test_holds($agent)` (`agent_door_guide.php`) is the only place that answers it, for the route, the tool and the guide; it reads the stored result (`ws_agent_test_passed()`, `agent-security-test-engine.md`).
- Another application, key or secret, or a later run that failed, closes the door's setting at the next call; a newer version of the test closes nothing. The door the agent has stays. Only the door's own calls read the result.

## What is checked before anything is saved?
- `ws_agent_door_set_check()`: `ws_agent_door_problem()`, no user name or password in the address, a token of 64 lower-case hex characters, sent anew every time: the stored one never goes to an address its giver did not name.
- A routine's fire address is refused (422 `address`), with or without a token: its token belongs to a person's Claude account and only a person enters it, so no trial could be answered.
- `api_http_check_url()`: https and public. Then the trial knock: signed as every knock, event `workspace.agent_door_check`, no `request_id`. A 2xx saves the door, sets its failures to 0 and the last knock to now; anything else saves nothing: 422 `door_not_answered` with `http_status` (0 for no answer) and the door's sentence, never the receiver's words.
- 409 `changed_meanwhile`: a person changed the door while the trial ran. A rehearsal sends, counts and saves nothing.
- 10 changes an hour for one application, trials included, then 429 (`WS_AGENT_DOOR_SETS_PER_HOUR`, a `waf_rate` counter). It is counted before the address is looked up.

## Where does the token go?
- Into `door_secret_sealed` as the form seals it, and the trial's headers. The parameter is `secret`: an idempotency record holds it only inside a keyed hash. No answer, line, log or error carries it.

## Who sees the change?
- A Site Log line, the door's state sentence in the drawer (`agent-door-words.md`) and one system line in each channel the agent works in, with the address's host only. A new token alone writes no channel line.

## Which addresses does a knock reach?
- Every knock, a person's door included, runs `pg_curl_run()` with `check_address`: the name is resolved and checked at each call, cURL is pinned to the checked address, no redirect is followed and at most 64 KB of the answer is read. A name that later leads into the site's network is not called; the row says "That address is inside this network and is not called." and the request stays in the queue.
- Architect (2026-12-26): the check holds for every door, a person's too, with no column for who set it. The form refuses a new private address with the same sentence (`ws_agents_settings_address_problem()`); one stored before stays, is not knocked, and `error` of `GET /workspace/agent-door` says why. A site that reaches its agent only inside its network uses the poll door.
- Behind `PROXY_ADDRESS` the proxy resolves the name itself: the check runs, the pin does not bind it.

Tests: tests/workspace_agent_door_set_test.php (calls in `helpers/agent_door_set_run.php`). On a sandbox a documentation address (203.0.113.0/24) on the loopback interface passes the check.
