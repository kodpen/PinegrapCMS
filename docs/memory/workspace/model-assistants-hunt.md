---
name: model-assistants-hunt
description: Bug hunts of the Workspace model assistants (#16174, 2026-12-19): Try error, cancelled requests, running state put back after a throw, key kept out of the error; what read clean
---

## What did the hunt fix? (#16174)
- An answer clears the error on the card also when no failure was counted (`ws_model_error_clears()`): the card's Try writes `door_error` without counting a failure, so it stayed under an assistant that answered requests again.
- A model assistant's request cancelled by the site (queued a day, `ws_model_queue_expired_where()`; or its assistant removed, in `ws_model_kick()`) is closed with `ws_model_requests_cancel()`: `ws_agent_request_cancel()` lets a flow's agent box waiting on it go on, and the asking message is stamped so open screens redraw the line under it. Before, the row alone was cancelled; the box waited for its hourly look and the line said waiting.
- The card's Try (`ws_model_agent_test()`) says a key that cannot be read before calling ("Its key is missing or cannot be read…"), not "refused the key (HTTP 401)". After an answer it adds "It does not answer requests yet:" and `ws_model_agent_missing()` (`ws_model_test_note()`): an assistant with no application or paused answered Try while `ws_model_kick()` passed its requests by.

## What did the second hunt fix? (2026-12-19)
- A step that threw left `ws_model_running()` set and its lock held: the hourly job (`job_parts`) and the designer's status call (`pg_design_ai_site_fault()`) catch the fault and go on; every later Pinegrap AI call of that run went to the assistant's API with its key and wrote through its application.
- Now `ws_model_run_as()` puts back what ran before in a `finally`; `ws_model_agent_run()` lets the lock go in a `finally` and runs `ws_model_agent_steps()`; the watchdog uses `ws_model_run_as()` too.
- A server that repeats the key in its error (a proxy in front of a model, a custom address) had it kept in `door_error` and shown on the card. `ws_model_key_hidden()` puts `[key]` in its place (keys of 8 characters or more) in `ws_model_http_error()`.
- Tests: `tests/workspace_model_agents_test.php`.

## What read clean?
- Second hunt: no redirect is followed (`pg_curl_run()` `follow` 0), so no key header reaches another host; the address is read from the row again after each step, so a changed address or key is used by the next call; a 400 naming parse ends in `ws_ai_final()` and then the "could not finish" sentence, never a loop; 401/429/5xx hold the assistant and `WS_AI_MAX_ATTEMPTS` ends the request; non-JSON and listed (Gemini) error bodies give a sentence; a paused or keyless assistant is passed by.
- Anthropic request and answer translation, cache marks, endpoint and headers per provider, the temperature retry, `ws_model_http_error()`, the hold and its doubling, `ws_model_channel_verdict()`, the run loop's lock, token refusal and row re-read, the emoji and conclude tools.
- The stale-running watchdog leaves an edit-held request alone through `ws_ai_finish_fail()`'s own hold check.

## What was left?
- A custom address given without `/v1` (`http://localhost:11434`) is called at `/chat/completions`, which Ollama does not serve; the field's hint shows `/v1`. Adding it would change addresses that work today.
- A paused or incomplete assistant's requests still wait a day before they are cancelled; failing them at once would be a behaviour decision.
- A deleted assistant's running request keeps the eye on its message; only the line under it is redrawn.
