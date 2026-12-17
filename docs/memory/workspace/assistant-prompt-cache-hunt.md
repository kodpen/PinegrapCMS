---
name: assistant-prompt-cache-hunt
description: Bug hunt of the assistant prompt cache (cached tokens, stable start, Anthropic's cache marks, use screens), 2026-12-17, #15922: what was fixed and what read clean
---

## What was fixed?
- `ws_ai_usage_tokens()` added Anthropic's `cache_read_input_tokens` and `cache_creation_input_tokens` to an OpenAI-shaped `prompt_tokens`, which already holds them (a gateway in front of Claude): Tokens showed the cached input twice. Now `prompt_tokens` decides the shape (`ai-tokens-cached.md`).
- DeepSeek's `prompt_cache_hit_tokens` was not read, so its cache reads were lost; Gemini's own shape did not hold the cached figure to the input.

## What read clean?
- Storing: `ws_ai_usage_add()` adds only `cache_read` to `tokens_cached`, beside `tokens_in`; a job's sums (`ws_assist_job_tokens_set()`, the end in `assist_jobs.php`) cast to int; a failed query reads 0 (`ws_talk_cache_read()`, the use screen).
- Screens hold cached to the input (`ws_ai_tokens_periods()`, `ws_talk_cache_view()`).
- Stable start: the system text (`ws_ai_system_prompt()`) has no moment, no count and no per-request value; the moment and presence stand after the told turns (`ws_ai_briefing_order()`).
- Cache marks: three at most (tools, system, the message before the newest), only on tool, system, text, `tool_use` or `tool_result` blocks, never on empty text; only built for the Anthropic API (`ws_model_payload()`), so no other provider gets `cache_control`.
