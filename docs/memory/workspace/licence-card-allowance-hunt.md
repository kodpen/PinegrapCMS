---
name: licence-card-allowance-hunt
description: Bug hunt of the licence card and the Pinegrap AI allowance of the day (#23921): six faults fixed (old key's hold, ended campaign, half answer, count of yesterday), what read clean, what was left
module: ai_quota
---

## What was fixed?
- A new subscription key left the old licence's hold standing: `workspace-ai-token-counter.md`.
- An `ai` block without its figures read as "no daily limit": the same file.
- A campaign stayed on the card, the row and the badge after its last day: `licence-card-campaigns.md`.
- A job that failed after midnight was closed as "out of tokens" by yesterday's count: `workspace-ai-allowance-refusal.md`.
- A raised allowance was not noticed when the count could not be read at the refusal: `workspace-ai-allowance-asked-again.md`.
- The settings said "Today's Pinegrap AI allowance is used up" the day after: `workspace-ai-allowance-refusal.md`.

## What read clean?
- The day's end in a site's other time zone; a used figure above the whole (day and extra); an allowance raised or lowered during the day; a daily limit of 0.
- Two campaigns, one with no end, a title or terms in one language alone, markup in them; the card opening by itself once.
- The Site keeper's extra beside a spent day, and the other way round; two screens that ask the licence at once (one asks).
- An answer to the old key while a new one is saved: the key is read from the database at each call, so only the one `GET /license` under way can bring it.

## What was left?
- An answer with no `ai` block at all (the gateway cannot reach its records) still empties the counter until the next one: the card shows no figure and no campaign for that time.
- A count kept without `resets_at` is never moved to a new day on the card; the gateway sends the field in every answer.
- The card and the badge show the kept answer: a site that asks Pinegrap AI nothing learns of a new campaign late (`workspace-ai-token-counter.md`: a panel page never calls out).

## How was it tried?
- Sandbox with a stand-in licence server and gateway, never the real ones (confirmed 1, 2026-12-31): the refusal, the key change on Site Settings, the card and the drawer at 1,440 and 390 px, light and dark, Turkish and English.

Related: docs/memory/workspace/licence-card-campaigns.md, docs/memory/workspace/workspace-ai-token-counter.md
