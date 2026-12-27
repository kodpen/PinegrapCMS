---
name: workspace-ai-request-refused
description: An AI service that refuses the request itself (HTTP 400, 413, 422), too long or another reason: what is said, one shortening, no hold, no repeat
---

## What is a refusal of the request?
- HTTP 400, 413 or 422 that speaks of what was sent. `ws_ai_refusal()` (pure, includes/workspace/ai_refusal.php) reads it as `too_long` or `refused`, from the error's code and message in the shapes of OpenAI, Anthropic, Gemini (a list) and plain text.
- Not one, and handled as before (hold, three tries): a model that is not served, a key or a bill (Gemini answers a wrong key with 400), any other status. A tool call the server could not read stays `format`.
- `too_long` is asked before `format` and before the model is forgotten: "This model's maximum context length…" holds the word model.

## What happens then?
- No hold: no other request waits, and the same words are never sent again.
- Too long: the conversation is made shorter once (`ws_ai_refusal_step_end()`), marked `shortened` in the state. A request at its first step is built again as a retry builds it (less of the channel or page) and is told at most a quarter of what was sent of its talk (`talk_most`), since a talk below half its limit is not shortened by a retry; a later one has its tool answers cut (`ws_ai_refusal_shorter()`), older ones more than the newest round.
- Refused again, or nothing to shorten, or another reason: that request alone ends, with an answer an earlier step wrote or with the sentence.
- A side read (`ai_side_read.php`) ends by itself and the request goes on without it. A flow's "Ask Pinegrap AI" and "Write a post" boxes fail at once instead of asking every hour. A bulk change does not try the slice again and names the reason.

## What does the person read?
- One of two sentences, `ws_ai_refusal_words()`, the same in the Assistant column, a talk, a channel, the Studio, a job and a form's AI button, with the name of whoever was asked: too long and what to do, or "refused the request (HTTP 400, <code>)".
- The code is shown only when it is letters and underscores; the service's own message never is, as it can hold a key or words of the conversation.
- The administrator still reads the message, cut and with the key hidden: Test connection, the card of Pinegrap AI (`config.ws_ai_error`) and of the assistant (`ws_agents.door_error`), without a failure counted. Too long leaves nothing on the card. The Site Log line has the status and the code alone.

## Why did a refused key say "could not be reached"?
- The third failed try always said "could not be reached or took too long to answer". Now a 4xx (not 408) that stands on the card when the request is given up is told as "answered with an error (HTTP 401)" (`ws_ai_refusal_last()`); no answer, 408 and 5xx keep the old sentence. Issue #21896.

## Tests
- tests/workspace_ai_request_refused_test.php, with tests/helpers/ai_request_refused_run.php (`ws_ai_step()` over rows in memory, a stand-in service).
