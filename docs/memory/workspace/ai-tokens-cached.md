---
name: ai-tokens-cached
description: How an assistant answer's usage is read for each provider (OpenAI, Responses, Anthropic, Gemini), the cached input tokens, the tokens_cached column of ws_ai_requests and ws_assist_jobs
---

## What does `ws_ai_usage_tokens()` give?
- `in` (everything sent, the cached part included), `out`, `cache_read` (input the provider read from its prompt cache) and `cache_written` (input Anthropic wrote to it), all ints, never below 0. Also `advisor` (`usage.advisor_tokens`), which is in none of the others: `ai-advisor-tokens-of-a-job.md`. Pure; `includes/workspace/agent_activity.php`; tests `tests/workspace_agent_activity_test.php`.

## How is each provider's usage read?
- OpenAI chat completions (also Gemini's OpenAI endpoint): `prompt_tokens` / `completion_tokens`; `prompt_tokens` already holds `prompt_tokens_details.cached_tokens`. Without details: DeepSeek's `prompt_cache_hit_tokens`, then `cache_read_input_tokens`.
- `prompt_tokens` present means this shape even when Anthropic's cache keys come beside it (a custom address or OpenRouter in front of Claude): they are never added to it. Before #15922 (2026-12-17) they were, and such a request showed its cached input twice in Tokens.
- Thinking: Gemini's OpenAI endpoint leaves it out of `completion_tokens` and holds it in `total_tokens` alone, so `out` is `total_tokens` less `in` wherever the total is above both (not in Anthropic's shape, whose `output_tokens` holds it). Before #22599 a thinking Gemini assistant's Tokens and monthly limit missed most of what it was billed for.
- Responses shape: `input_tokens` / `output_tokens`, with `input_tokens_details.cached_tokens` inside `input_tokens`.
- Anthropic (kept as it came by `ws_model_anthropic_answer()`): `input_tokens` is only what came after the last cache mark, so `cache_read_input_tokens` and `cache_creation_input_tokens` are added to give `in`. Seen when either key is present.
- Gemini's own shape (`usageMetadata` at the top, no `usage`): `promptTokenCount` holds `cachedContentTokenCount`; `out` is `candidatesTokenCount` + `thoughtsTokenCount`.
- A cached figure above the input is held to it (Gemini's own shape too). Every figure and sum is held to INT UNSIGNED's top (`WS_AI_TOKENS_MAX`), and `ws_ai_usage_add()` adds with `LEAST()`. Field names checked against each provider's documentation on 2026-12-15.

## Where are the cached tokens kept?
- `tokens_cached` INT UNSIGNED NOT NULL DEFAULT 0 in `ws_ai_requests` and `ws_assist_jobs`, step 11.0.327 (`upgrade_2026_11_0_ws_ai_tokens_cached()`, #15608); rows that exist read 0. Owner decision: `workflow/decisions-made-schema-70.md`.
- Only `cache_read` is stored; what was written to the cache is read but not kept (a further column is asked again, per the decision).
- `ws_ai_usage_add()` adds it to the request beside `tokens_in` / `tokens_out` once `ws_ai_tokens_cached_ready()` (both columns present); before the step it writes the two old columns as before.
- A job's columns are the sums of its requests: `ws_assist_job_tokens_set()` builds the SET list (used by `assist_record.php` and `assist_second.php`), and the job's end in `assist_jobs.php` sums `tokens_cached` too.

## Where is it shown?
- `ai-tokens-cached-screens.md`. The whole feature and the share measured: `assistant-prompt-cache-overview.md`. Anthropic's marks: `anthropic-cache-marks.md`; the stable start: `ai-request-stable-start.md`.

## What is not verified?
- Not tried on a database: the step, the update and the sums.
