---
name: bug-hunt-areas-ai-token-counter
description: Bug hunt of Pinegrap AI's daily token counter (includes/fn/ai_quota.php, ws_ai_quota_refresh(), the licence card and the settings row): the three faults fixed in PR #13848 and what read clean
module: ai_quota
---

## What was read?
- `includes/fn/ai_quota.php`, `ws_ai_quota_keep()` / `ws_ai_quota_refresh()` and the facts line in `includes/workspace/ai.php`, the licence card (`license_check('bar')` in `includes/fn/output.php`), the key change in `includes/settings/general.save.php`, with `tests/ai_quota_test.php` and `tests/settings_ai_voice_rows_test.php`.

## Which faults were fixed (PR #13848)?
- Stale read-back: `pg_config_text()` caches a row for the whole request and a write does not refresh it, so a figure kept after a call was not read back in the same request; a job refused for the day's limit saw a count under it and was marked failed. Now `pg_ai_quota_save()` keeps the figure in `pg_ai_quota_kept()`, which `pg_ai_quota()` reads first.
- A 429 asked `/license` only when the kept figure was over `PG_AI_QUOTA_TTL` old, so the counter stayed green while calls were refused. Now `pg_ai_quota_ask()` asks after every 429 while the kept figure is not at the limit; after a 200 the old rule (due and not asked in this request within the TTL) stays.
- A replaced subscription key kept the old licence's count under the new licence's days until the next AI call. The key change in Site Settings › General now calls `pg_ai_quota_forget()`.

## What read clean?
- Reading the gateway's `ai` block (odd values, ISO and unix times), which answers are kept (`ws_ai_quota_keep()`), the day's end in `pg_ai_quota_view()`, tones and percent, the unlimited line, the card's HTML and escaping, the settings row's facts line, a model assistant's calls never asking `/license`.

## What was left open?
- A 429 that is a per-minute rate limit, not the day's limit, asks `/license` once per refused call while the figure stays under the limit: bounded by the calls themselves, so left as it is.
