---
name: bug-hunt-areas-model-assistants
description: Bug hunt of Workspace model assistants (2026-12-05, #13654): model_agents.php, its calls to OpenAI-compatible and Anthropic APIs, settings and replies; four fixes, what read clean, what is left
---

## Which area was it?
- "Workspace model assistants": `includes/workspace/model_agents.php` (ws_agents of kind `model`), its callers in `ai.php`, `agents_settings.php`, `engine_ai.php`, the assist card and flow box, and `tests/workspace_model_agents_test.php`. PR #13654.

## What was fixed?
- An OpenAI or Azure assistant on a reasoning model (o-series, gpt-5) failed every request with HTTP 400 for the loop's `temperature`, while Try (which sends none) passed: `ws_model_http()` asks once more without `temperature` and `top_p` when `ws_model_sampling_refused()` reads a 400 naming them.
- An Azure address pasted with its `?api-version=` got `/chat/completions` after the query: `ws_model_endpoint()` puts the query after the path.
- An assistant paused, deleted or left without its key while its pass ran kept answering its queue for the rest of the pass (up to 300 s and 20 requests from the hourly job): `ws_model_agent_run()` asks `ws_model_agent_blocked()` of the row read after each step.
- Gemini's OpenAI-compatible API answers an error as a list (`[{"error": {...}}]`); the failure sentence lost its reason: `ws_model_http_error()` reads the first item.

## What was read and found clean?
- The Anthropic translation both ways (system, tool_use/tool_result order, ids, empty schemas, `ws_ai_final()` without tools, stop reasons), the headers per provider, the hold and its doubling, the watchdog, the token-limit refusal, the channel verdict, the emoji, conclude and offer of an answer, the card's save checks and key handling, `pg_ai_state()` inside a model's request.

## What is left?
- A request to an assistant that lacks its key or application waits silently until the watchdog cancels it after a day; whether it should fail at once is a behaviour question, not changed.
- A 400 from a reasoning model now costs one extra refused call per step; nothing remembers the model's refusal between steps.
