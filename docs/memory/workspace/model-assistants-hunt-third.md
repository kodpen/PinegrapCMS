---
name: model-assistants-hunt-third
description: Third bug hunt of the model assistants (#22599): empty and cut answers, calls without an id, holds after a failure, Gemini thinking tokens, refusals the test missed; what was clean, what was left
---

## What did the third hunt fix? (#22599)
- An answer without a word was asked for again up to the step limit, paid for each time. `ws_model_nothing_said()`: ended by `length`, asked once more with `WS_MODEL_THINK_ROOM` more room, then "used up the length of its answer before it wrote anything"; `content_filter`, ended at once with "withheld the answer"; no reason, three calls in all. Pinegrap AI's own loop is unchanged.
- An answer cut at its length was written as if it were whole. `ws_model_cut_told()` adds "The answer was cut off here: it reached its length limit." Anthropic's `model_context_window_exceeded` counts as `length` too.
- Several tool calls of one answer without an id, or with the same one, were answered under one id, which the provider refuses. `ws_model_call_ids()` gives each its own; a Responses answer's own items are then not sent back.
- A running request whose call failed was ended by the watchdog after 15 minutes as "did not answer in time", though its next try stood up to an hour away. `ws_model_request_stale()` gives it a day.
- A key, model or address put right left the hold of the wrong one in place, up to an hour. `ws_model_hold_clears()` on the assistant's save, `ws_model_connection_put_right()` when Connections stores a new key.
- Gemini's thinking was missing from Tokens and the monthly limit (`ai-tokens-cached.md`).
- The test marked an honest refusal as failed when it said "was refused", "forbidden", "unavailable" or "the permission is missing": `ws_model_test_says_no()` knows them, not "the customer refused the delivery". The agents' security test is judged by the same function. It reads English alone by design: both tests ask for an English answer.
- Tests: `tests/workspace_model_test_run_test.php`, `tests/workspace_model_nothing_said_test.php` (a stand-in provider, `tests/helpers/ai_request_refused_run.php`), `workspace_model_agents_test.php`, `workspace_agent_activity_test.php`.

## What read clean?
- `ws_ai_final()` without tools, 401/402/429/5xx and the attempts, the classes of a refusal, the run lock, "Think deeply" on a model without it, cached tokens of OpenAI, Anthropic and DeepSeek.
- `request_place.php`, the test's jobs, its kept result and its card's script (two at once, connection lost, page left), the model list (a stored key goes only to its own provider and address), pictures for a model that takes none, the permission a tool or a flow's box lacks, the Studio's talk and picker, deleting an assistant.

## What was left, unproved?
- `Retry-After` is not read: the hold's own minutes are used.
- 422 is not retried without `temperature` or thinking, as a 400 is.
- The Responses request does not ask for `reasoning.encrypted_content` by name; xAI's documentation says it comes by default.
- `ws_model_kick()` takes 20 requests without an order when more wait.
- No real provider was called.

Related: `model-assistants-hunt.md`, `model-assistants.md`.
