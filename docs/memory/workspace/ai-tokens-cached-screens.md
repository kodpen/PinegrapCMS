---
name: ai-tokens-cached-screens
description: Where the tokens an assistant read from the provider's prompt cache are shown: an agent's token line, Use by person's Tokens column, the panel Assistant's Context row
---

## Which screens show the cached tokens?
- Built by #15673. They come from `tokens_cached` of `ws_ai_requests` (`ai-tokens-cached.md`), a part of `tokens_in`; read only once `ws_ai_tokens_cached_ready()`. The token line and Use by person show nothing when nothing was read from a cache; the Context row shows its line, "0 tokens · 0%" too, once an answer counted tokens.
- A model assistant's facts in Site Settings › Assistants and agents (and Pinegrap AI's card): `ws_ai_tokens_text()` reads "1,200 in (800 from the cache), 90 out" for each period; `ws_ai_tokens_periods()` sums `cached`, held to the input.
- Use by person: the Tokens cell (and the Total row) has a quiet line "48,000 from the cache" under the figure (`.ws-use-cached`), its title "Input tokens the provider read from its prompt cache, counted in Tokens". `ws_assistant_use_sql()` sums `tokens_cached` as `cached` (0 before the column); the answer carries `cached` for each person and the total.
- The panel Assistant's Context row, opened: a fourth line "Read from the cache" with "N tokens · P%" (its title says it is the share of what was sent), over the requests of the turns told since the last New conversation (`ws_talk_cache_read()`, by `message_id` on `idx_message`; `ws_talk_cache_view()` pure). None for Claude (its runs count no tokens here), before any answer, and after New conversation.

## What was left out?
- The Studio's own Context row (`designer-assistant-context.md`) counts its work file, not requests: no cache line there.
- What was written to Anthropic's cache is read but never stored, so never shown.

Tests: `tests/workspace_agent_activity_test.php`, `tests/assistant_use_by_person_test.php`, `tests/ai_prompt_cache_callers_test.php`.
