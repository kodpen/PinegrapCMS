---
name: workspace-ai-token-counter
description: Pinegrap AI's daily token counter on the licence card and the Pinegrap AI settings row: where the figure and the tokens read from the cache come from, when it is asked again, when the day ends
module: ai_quota
---

## What does the counter show?
- Under "days remaining" in the account menu's licence card (`license_check('bar')`, only while the licence is valid): "Pinegrap AI today", "1,234 / 5,000 tokens" or "1,234 tokens, no daily limit", a 3px bar while there is a limit, "Starts again at 00:00" in the site's clock. `pg_ai_quota_card_html()`.
- On the facts line of Pinegrap AI's drawer in Site Settings, after this site's 7/30 day tokens: "Licence today: 1,234 / 5,000 tokens" (`ws_ai_drawer_html()`, value `quota`).
- Both then say "Read from the cache: 1,234,567" (`pg_ai_quota_cached_line()`), only above zero and with no ratio: the gateway's rate may change.
- Tone: green, amber from 80%, red at the limit. Nothing is shown before the gateway has answered once, or when AI is not part of the licence.

## Whose tokens are counted?
- The licence's, every site and key of it together, as the gateway (ai.pinegrap.com) counts them. `used` is prompt and completion tokens added up, with those read from the cache at a lower rate; `used_cached` is their raw number, so it can be above `used` and is never called a part of it.
- This site's 7/30 day line and a model assistant's monthly limit stay in raw tokens.
- Owner (2026-11-27): one count per licence, the numbers are totals, the day follows Istanbul time, a daily limit of 0 means no limit (calls are still counted). Over the limit the gateway answers 429 (what a request does then: `workspace-ai-allowance-refusal.md`); AI not in the licence, 403.

## Where does the figure come from?
- The gateway's `GET /v1/license` answer carries an `ai` block: `enabled`, `daily_tokens` (0 = no limit), `used`, `used_cached`, `remaining`, `day`, `resets_at` (ISO, +03:00). `pg_ai_quota_from()` keeps enabled, limit, used, resets_at, the check time, and used_cached only when it came as a whole number from zero up: an older gateway sends none and nothing is shown.
- An `ai` block without a number for `daily_tokens` or `used` is not known, so nothing is shown and no duty starts: 0 means "no daily limit" (#23921).
- With it, when sent and well formed: `base_daily_tokens`, `campaigns`, `site_keeper`, `searches_*`, `advisor_*`, `strong_*_cents` (`pg_ai_quota_more()`, `includes/workspace/ai_quota_more.php`): an odd value is dropped, at most ten campaigns, their texts plain, a title to 120 characters and terms to 600 (#23668). What the card and the row show of them: `licence-card-campaigns.md`.
- Kept as the config_text row `ws_ai_quota` (JSON), so a panel page reads it without a call (`pg_ai_quota()`, `pg_ai_quota_save()`). No schema change.
- `ws_ai_quota_keep()` keeps only the gateway's own licence answer: a 200 with `valid`, or its refusal of the key. Another page or no answer leaves the row.
- A new subscription key forgets the row, the hold and its reason (`pg_ai_quota_forget()`; #23921).

## When is it asked again?
- At every licence check (`ws_ai_license_check()`, every 6 hours or forced from the settings).
- After a chat call to the gateway answered 200 or 429: `ws_ai_quota_refresh()` asks `/license` (5 s timeout) when the kept figure is older than `PG_AI_QUOTA_TTL` (60 s) or from a day that has ended, at most once a minute in one request. A model assistant's own API is never asked.
- While the day's allowance is spent and a question waits: every five minutes at most (`workspace-ai-allowance-asked-again.md`).
- The licence card never calls out: a panel page shows the kept figure.

## What happens when the day ends?
- `pg_ai_quota_view()` counts 0 (the cached figure too) from the kept `resets_at` on, and moves the reset on by whole days, until the gateway is asked again.

## Tests
- `tests/ai_quota_test.php`: the answer, the row, when it is due, the day's end, the card. `tests/settings_ai_voice_rows_test.php`, `tests/ai_quota_card_test.php`.
