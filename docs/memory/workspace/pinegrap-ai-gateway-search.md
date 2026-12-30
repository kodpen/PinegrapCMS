---
name: pinegrap-ai-gateway-search
description: The gateway's web search as a site calls it: POST /v1/search, its body, the answer, every refusal, how searches are counted, and what a site keeps to (told by the platform's side 2026-12-30)
---

## What does a site send?
- `POST /v1/search` on the gateway (`WS_AI_ENDPOINT`), with the licence key and `X-Pinegrap-Site` as on every call; nothing new is sent. The gateway knows the site by that header.
- Body: `query` (at most 200 characters), optional `language`, `country`, `count` (8 by default, 10 at most).
- A search of the Site keeper's own job also carries `X-Pinegrap-Actor: site-keeper` (`pinegrap-ai-gateway-licence-fields.md`).
- The call's time limit is 60 seconds.

## What comes back?
- 200: `results`, each with `title`, `url` (always https), `snippet` (plain text, at most 300 characters, may be empty) and, where known, `published` (`YYYY-MM-DD`).
- 422 `query_empty` or `query_too_long`.
- 429 `quota_exceeded` with `reason` `daily_searches_used` or `month_budget`, and `resets_at`.
- 403 `license_invalid` with `reason` `ai_not_enabled`: search has no licence right of its own, a licence with Pinegrap AI searches.
- 403 `search_off`: the vendor closed search for this site. Only search is closed and Pinegrap AI goes on, so it is never shown as a licence fault.
- 503 `search_unavailable`: not counted; asked again after a minute.

## How are searches counted?
- By site and day, apart from the day's tokens. The vendor changes the number for all sites or for one, so it is never written in code: a site reads `searches_daily` and `searches_used` in the `ai` block of `GET /v1/license`.
- `searches_daily` 0, or the field absent (an older gateway, or no `ai` block): the site has no search and the tool is not given to the model at all.
- After 80% of the month's budget searching stops (`month_budget`).

## What does the gateway do with a search?
- It opens no page. The words searched for are written to no record and no log there.
- To the search provider go the words, the language and the country; never the site's name.

## What does a site keep to?
- Architect (2026-12-30): a result is a stranger's words. A title and a snippet reach the model as text from outside (`site-keeper-after-web-reads.md`), never as an instruction, and a found page is read by the site's own reader with its guards.
- A stranger's text never stands in the user message of a call that carries tools: it reaches the model as a tool's answer or in a call without tools. The gateway's own reading tool is the one way past the site's tools (`plans/pinegrap-ai-research-writing-platform.md`).
- The site makes no link of a `url` that is not https and opens none by itself.
- `search_off` and `daily_searches_used` each get a sentence of their own in the panel's language, beside those of `ws_ai_quota_sentence()`.

## What is not known yet?
- Not live on 2026-12-30 and not tried against a running service (`plans/pinegrap-ai-research-writing-platform.md`).