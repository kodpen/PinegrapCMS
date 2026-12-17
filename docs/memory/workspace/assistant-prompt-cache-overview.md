---
name: assistant-prompt-cache-overview
description: Start file of the assistant prompt cache (Context caching): why, what was found, which PR built what, the rules a change keeps, the share read from the cache on the test site
---

## What is it for?
- Owner (2026-12-15, agent channel message 2402): "asistana sor gibi alanlarda Context Caching için eksiğimiz var mı kontrol et, gelişmiş özellikler düşünüyorum".
- An agent's loop sends the same system text and tools again with every tool call, so most of each request is text the provider has just read.

## What was found before?
- No request marked anything to be cached: `ws_model_anthropic_request()` sent `system`, `tools` and `messages` with no `cache_control`.
- No reader counted cached tokens: `ws_ai_usage_tokens()` read only `prompt_tokens` / `input_tokens` and the output.
- The system text began with "Now: <date, time>", so no two requests of a talk shared even their first line.

## Which PR built what, in which file?
- #15608: the cached tokens read for each provider's shape, kept in `tokens_cached` (`workflow/decisions-made-schema-70.md`): [[ai-tokens-cached]].
- #15639: the stable start of the system text and the first message: [[ai-request-stable-start]].
- #15655: Anthropic's cache marks: [[anthropic-cache-marks]].
- #15673: the other callers (the Studio's Assistant, a flow's "Complete with an assistant" and its review, Claude's daily summary) and the screens (an agent's token line, "Use by person", the panel Assistant's Context row): [[ai-tokens-cached-screens]].
- #15922, the bug hunt: [[assistant-prompt-cache-hunt]].

## Which rules does a change keep?
- Only an unchanged start of a request is cached: OpenAI and Gemini cache a repeated start by themselves, Anthropic up to its marks.
- What changes between two requests of one talk (the moment, presence, the latest messages, the request) stands after what does not (rules, tools, the channel's standing text); `tests/ai_prompt_stable_start_test.php` compares two starts byte for byte.
- Four marks at most; no mark on a start shorter than the model's least cached length.
- `tokens_in` holds everything sent; `tokens_cached` is the part of it read from a cache.
- Each field name of a provider is checked against its documentation of the day before it is built on.

## What share was read from the cache?
- Before: no share exists. Nothing was marked, so none for an Anthropic model by construction; what providers that cache by themselves read was never counted.
- After, on the test site, 2026-12-17: "Use by person", "Last 30 days": 32 requests, 65,521 tokens (65,171 in, 350 out), one person, no "from the cache" line: none counted. The line is also missing where the column is, so this does not prove the column there.
- Why it says little: the test site has no model assistant with its own provider key; every counted request was Pinegrap AI's, through the licence's service, about 2,050 tokens a request on average.
- No request of an Anthropic model with the marks has run on a real site, so the share the marks give is not measured. The unit tests and the provider's documentation of the day stand for them.
- To measure it: a model assistant with an Anthropic key on a site, a talk of several turns with tool calls, then the panel Assistant's Context row ("Read from the cache", "N tokens · P%") and "Use by person".

## What was left out?
- Claude: the site makes no model request for it (`ws_claude_fire()` only starts its routine), so no marks and no count; its briefs keep the stable order.
- Still with the moment in their head: digest, agent preambles, MCP ask, Claude's page brief.
- What was written to Anthropic's cache is read but never kept or shown; the Studio's own Context row has no cache line.

## What was never tried on a live provider?
- A request with the marks on a real Anthropic key: tested on the request's shape only.
- No answer on the test site held a cached part: the cached fields are tested only on the documented shapes.
- The migration step, the update and a job's sums on a database.
