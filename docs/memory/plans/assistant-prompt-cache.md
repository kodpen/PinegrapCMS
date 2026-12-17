---
name: assistant-prompt-cache
description: Plan (owner 2026-12-15): assistant requests use the providers' prompt caching: cached tokens counted, a stable start of every request, Anthropic's cache marks, the use screens; the steps
priority: 6
---

## What is it for?
- Owner (2026-12-15, agent channel message 2402): "asistana sor gibi alanlarda Context Caching için eksiğimiz var mı kontrol et, gelişmiş özellikler düşünüyorum".
- Found: no request marks anything to be cached and no reader counts cached tokens. `ws_ai_usage_tokens()` (`includes/workspace/agent_activity.php`) reads only `prompt_tokens` / `input_tokens` and the output; `ws_model_anthropic_request()` (`model_agents.php`) sends `system`, `tools` and `messages` with no `cache_control`.
- An agent's loop sends the same system text and tools again with every tool call, so most of each request is text the provider has just read.

## What is known?
- Anthropic caches only what a request marks (`cache_control` of type `ephemeral` on the last block of the part to keep; the order is tools, system, messages) and reports `cache_creation_input_tokens` and `cache_read_input_tokens` beside `input_tokens`, which then no longer holds them: a reader that does not add them shows less than was sent.
- OpenAI and Gemini cache a repeated start of a request by themselves and report it (`usage.prompt_tokens_details.cached_tokens`; `usageMetadata.cachedContentTokenCount`).
- Either way only an unchanged start is cached. `ws_ai_system_prompt()` (`includes/workspace/ai.php`) begins with `ws_ai_briefing_head()`, the part that holds the person and the moment.
- A step checks each field name against the provider's documentation of the day before it builds on it.

## Steps (claim as `[plan:assistant-prompt-cache] APC<n> — <topic>`)
- APC1 (M) Count: `ws_ai_usage_tokens()` also gives the cached tokens read and written for each provider's shape, and `in` holds everything that was sent. The tokens read from the cache are stored in the new column of `ws_ai_requests` and `ws_assist_jobs` (`workflow/decisions-made-schema-70.md`), added by this step's migration.

- APC2 (M) after APC1: a stable start. What changes between two requests of one talk (the moment, presence, the latest messages) stands after what does not (rules, tools, the channel's standing text); a pure test builds two requests of one talk and compares their starts byte for byte.

- APC3 (M) after APC2: Anthropic's marks in `ws_model_anthropic_request()`: the end of the tools, the end of the system text, the last message before the newest; four marks at most; no mark on a request shorter than the model's least cached length.

- APC4 (M) after APC3: the other callers (Claude's own key in `claude.php`, the Studio's Assistant, flows' "Complete with an assistant") through the same builder; the Assistant's Context row and the use screens show what was read from the cache.

- APC5 (S) after APC4: Close-out, by the architect, with the share of tokens read from the cache on the test site before and after.

## What does it wait for?
- Nothing now: the talk's steps, which worked in the same files, have landed (`workspace/assistant-talk-overview.md`). APC4's use screens stand on "Use by person" (`workspace/assistant-use-by-person.md`).

## Open questions (asked when the step is claimed)
- None.
