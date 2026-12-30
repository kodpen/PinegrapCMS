---
name: pinegrap-ai-gateway-licence-fields
description: The ai block of the gateway's licence answer (told 2026-12-30): daily tokens, campaigns, the Site keeper's extra allowance, search and advisor figures, the month's budget
---

## Which fields does the `ai` block carry?
- `daily_tokens`: today's allowance, a campaign included. `base_daily_tokens`: the licence's own. A site that reads only `daily_tokens` already gets a campaign for all.
- `campaigns`: those in force now, an empty list when none. Each: `id`, `multiplier`, `applies_to` (`all` or `site_keeper`), `starts_on`, `ends_on` (the last day for this licence, that day included, Istanbul time; `null` when no end is set), `title` and `terms` (each with `tr` and `en`; at most 100 and 500 characters).
- `site_keeper`: only while the keeper has an extra allowance: `extra_tokens`, `extra_used`.
- `searches_daily`, `searches_used`: of the asking site (`pinegrap-ai-gateway-search.md`).
- `advisor_daily`, `advisor_used`, `advisor_tokens`, `strong_daily_cents`, `strong_used_cents`: totals of all the licence's sites. The last two are US cents and hold the advisor's questions too.
- `unattended_stop`: in every answer, a list, empty for now; the vendor keeps it (`site-keeper-licence-answer.md`).
- An older gateway sends none of the new fields: absent means no campaign, no extra allowance, no search. While the gateway cannot reach its records the whole `ai` block is absent, as before.

## How is a call of the Site keeper marked?
- Every call the keeper's own job sends (`POST /v1/chat/completions`, `POST /v1/search`) carries the header `X-Pinegrap-Actor: site-keeper`; no other call does. Without it a keeper's campaign does not work and the call counts from the shared day as before.
- Architect (2026-12-30): the header is set where the run's owner is the Site keeper, from the server's own state, never from anything a request carries: it draws from an allowance of its own.

## How is the keeper's day counted with an extra allowance?
- The keeper's day = its share x `daily_tokens` + `site_keeper.extra_tokens`.
- The gateway takes the keeper's calls from the extra allowance first and does not show them in `used`. So with `used >= daily_tokens` the keeper still works while `extra_used < extra_tokens`.

## What changed about the month's budget?
- It renews on the 20th, not on the 1st. The `Retry-After` of a `month_budget` refusal gives the next midnight, not the renewal day, so that a site asks again each day; no sentence prints it as the day the budget renews.

## Where is the full definition?
- `https://api.kodpen.com/openapi-ai.json` once the release is out (Pinegrap AI 1.3.0). Not live on 2026-12-30; nothing here was tried against a running service.