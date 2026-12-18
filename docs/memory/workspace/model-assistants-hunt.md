---
name: model-assistants-hunt
description: Bug hunt of the Workspace model assistants (#16174): the Try error cleared by an answer, cancelled requests closed on screens and flow boxes, Try naming what is missing; what read clean
---

## What did the hunt fix? (#16174)
- An answer clears the error on the card also when no failure was counted (`ws_model_error_clears()`): the card's Try writes `door_error` without counting a failure, so it stayed under an assistant that answered requests again.
- A model assistant's request cancelled by the site (queued a day, `ws_model_queue_expired_where()`; or its assistant removed, in `ws_model_kick()`) is closed with `ws_model_requests_cancel()`: `ws_agent_request_cancel()` lets a flow's agent box waiting on it go on, and the asking message is stamped so open screens redraw the line under it. Before, the row alone was cancelled; the box waited for its hourly look and the line said waiting.
- The card's Try (`ws_model_agent_test()`) says a key that cannot be read before calling ("Its key is missing or cannot be read…"), not "refused the key (HTTP 401)". After an answer it adds "It does not answer requests yet:" and `ws_model_agent_missing()` (`ws_model_test_note()`): an assistant with no application or paused answered Try while `ws_model_kick()` passed its requests by.

## What read clean?
- Anthropic request and answer translation, cache marks, endpoint and headers per provider, the temperature retry, `ws_model_http_error()`, the hold and its doubling, `ws_model_channel_verdict()`, the run loop's lock, token refusal and row re-read, the emoji and conclude tools.
- The stale-running watchdog leaves an edit-held request alone through `ws_ai_finish_fail()`'s own hold check.

## What was left?
- A paused or incomplete assistant's requests still wait a day before they are cancelled; failing them at once would be a behaviour decision.
- A deleted assistant's running request keeps the eye on its message; only the line under it is redrawn.
