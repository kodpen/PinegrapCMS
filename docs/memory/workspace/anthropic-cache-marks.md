---
name: anthropic-cache-marks
description: The prompt cache marks an Anthropic (Claude) model assistant request carries: where they go, the least cached length, why the newest message is left out, what Anthropic's page said (2026-12-16)
---

## Where are the marks?
- `ws_model_anthropic_cache_marks()` (#15655; pure, `includes/workspace/model_agents.php`), the last step of `ws_model_anthropic_request()`: `cache_control` `{"type":"ephemeral"}` (5-minute) on the last tool, on the system text (then sent as one text block, not a string) and on the last block of the message before the newest. Three marks; the API takes four.
- The newest message is the one that changes between requests (the request with its moment, or the tool answers just read); what stands before it is sent again by the next request of the talk or loop, so that request reads it from the cache.
- A request with one message marks no message. `ws_ai_final()` (no tools) marks only the system text and the message.

## When is no mark set?
- When the request's start up to that place, counted in the order tools, system, messages, is shorter than `WS_MODEL_ANTHROPIC_CACHE_MIN` (512) tokens, guessed as JSON characters / `WS_MODEL_ANTHROPIC_CACHE_CHARS` (4). The card's Try and short requests go out unmarked.
- 512 is the least any Anthropic model caches. Older models want 1,024 to 4,096; there a mark on a shorter start is answered uncached with no error and no write charge, so no model table is kept (model names are not written in the repo, `model-assistants-anthropic.md`).

## What did Anthropic's page say? (read 2026-12-16)
- Up to 4 explicit breakpoints; `cache_control` on tool definitions, system blocks, message text / `tool_use` / `tool_result` blocks, never on empty text or thinking. A breakpoint looks back at most 20 blocks for an earlier hit.
- Least cached length: 512 tokens (newest models), 1,024, 2,048 or 4,096 for older ones.
- Usage: `input_tokens` is only what follows the last mark; `cache_creation_input_tokens` and `cache_read_input_tokens` beside it (read by `ws_ai_usage_tokens()`, `ai-tokens-cached.md`).

## What is not verified?
- No call with a real key; tested on the request's shape (`tests/workspace_model_agents_test.php`, `test_workspace_model_anthropic_cache_marks`). No request with the marks has run on a real site, so the share read from the cache is not measured (`assistant-prompt-cache-overview.md`).
