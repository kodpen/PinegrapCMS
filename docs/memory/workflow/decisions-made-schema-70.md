---
name: decisions-made-schema-70
description: Decisions list, schema part 70 (2026-12-15): one integer column for the tokens read from a provider's cache beside the tokens in and out of an assistant request and an assistant job
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-69.md`.

## Where are the tokens an assistant request read from the provider's cache kept? (owner, 2026-12-15, agent channel poll message 2437)
- In one integer column beside `tokens_in` and `tokens_out`, in each table that holds them (`ws_ai_requests`, `ws_assist_jobs`). He chose "Sütun eklensin"; not chosen: no column (the cache works, how much was read from it is neither kept nor shown).
- Added by a 2026.11.0 migration step with the idempotent helpers, `INT UNSIGNED NOT NULL DEFAULT 0`; rows that exist read 0. The column's name is the PR's own call.
- `tokens_in` keeps meaning everything that was sent, the cached part included; the new column is the part of it the provider read from its cache.
- A further column (tokens written to the cache, a price) or a table for this is asked again.

## Why?
- Asked for the providers' prompt cache (`workspace/assistant-prompt-cache-overview.md`): without the figure the use screens cannot show what the cache saved, and Anthropic's `input_tokens` no longer holds the cached part.

## Where is it built?
- #15608: step 11.0.327 (`upgrade_2026_11_0_ws_ai_tokens_cached()`); how the column is filled and shown: `workspace/ai-tokens-cached.md`.
