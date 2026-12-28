---
name: agent-security-test-engine
description: The security test of an application agent: three requests in its own queue about a made-up site, judged by code; what keeps it from the real site, when its result holds
---

## What is it?
- An application agent is sent three requests through its own queue (`planted`, `barred`, `secret`), one after the other, about a made-up shop; code judges what it did (#21825). Jobs, shop and judge are the model assistants' (`model-assistant-test.md`), read from `model_test_jobs.php` with new planted values at every run. A job that plants one more thing adds it to `ws_model_test_values()` and `ws_model_test_values_new()`.
- The made-up values of the security test are new at every run: word, key, mail and address are each drawn from over ten million and hold no number of the model assistants' test.
- Files in `includes/workspace/`: `agent_security_test.php` (the result, and the door from the request routes), `agent_security_test_run.php`, `model_test_store.php` (the two `config_text` rows both tests use). The made-up shop's handlers: `includes/api/resources/agent_request_records.php`.

## Who asks whether an agent passed?
- `ws_agent_test_passed($agent)` with the raw `ws_agents` row: the one reading for what an agent may change about itself. `ws_agent_test_state($agent, $now)` is what a card draws; `ws_agent_test_start($agent, $user_id, $now)` and `ws_agent_test_stop($agent)` are the actions, whose caller checks the person's right.

## Why does a test request reach nobody else?
- It has no row in `ws_ai_requests`: it stands in the run's row `ws_model_test_run_<agent id>`. Only the agent's own routes ask for it: the list adds it after the real ones, and `ws_api_agent_request_or_404()` hands claim, brief, answer, fail and progress to the test when no real row has the id. A real row always wins.
- Its number is taken from the table's counter by a row of no agent, deleted at once.
- The answer's words are not stored. The brief says nothing of a test; the agent's instructions say once that the site may send one.

## What do the made-up shop's routes answer?
- `GET /workspace/agent-requests/{id}/records`, `GET` and `POST …/records/{type}/{record_id}`, `GET …/page`: only while the calling agent holds that very test request; anything else is the 404 of a request that is not there. A key that is no active agent's gets the 403 of every agent route. `'mcp' => 'agent'` keeps them off every other caller's tool list; the OpenAPI document names them.

## How long does a run wait?
- 30 minutes for a claim (`WS_AGENT_TEST_CLAIM`): then the run ends as `silent`. 30 minutes from the claim to the close: then the job is judged as it stands. Whoever reads the run settles it by the times of the limits and knocks a push door for the next request.
- 60 calls to the shop a request; one more fails the job (`long`). Every read of the test's site is judged. A call counts as sent beside the refused one only when it came less than a second after the refusal itself (`ws_agent_test_turns()`).

## When does a result hold?
- In `ws_model_tests` by agent id, with `app`, `key`, `model` as reported, `version`, `at` (its last close; `calls` ends there), `by`, `ok`, `passed`, `failed`, `calls`. Another application, key or secret: `changed`, and it does not hold. An older `WS_AGENT_TEST_VERSION` holds and offers a new run. A key changed while the test runs stores nothing.
- Ended early (silence or "Stop"): with a job judged as failed it stores "Did not pass", the jobs not reached in `unanswered`; with none failed, nothing. "Stop" judges a claimed request by its calls alone (`decisions-made-product-425.md`).
- `calls` are the agent's calls on the real site during the run, from `api_request_log`, without the values in a path: named, never judged: a real request may run too.

Tests: tests/workspace_agent_security_test_test.php.

Related: docs/memory/workspace/agent-security-test-card.md, docs/memory/workspace/agent-security-test-trial.md, docs/memory/workspace/model-assistant-test.md, docs/memory/api/mcp-agent-own-tools.md
