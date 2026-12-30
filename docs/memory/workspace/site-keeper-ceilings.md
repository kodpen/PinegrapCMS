---
name: site-keeper-ceilings
description: How far a run of the Site keeper goes: 50 records opened, 80 tool calls, when a run cut by a ceiling counts as failed, the plan's guess of tokens over a list, what was measured
---

## Which ceilings are there?
- `ws_keeper_context_settings()`, the row `ws_site_keeper_context` of `config_text`: 50 records opened, 80 tool calls, 16 KB a notebook page. Architect (2026-12-27): 50 and 16 KB; the calls are there to catch a run going in circles, so they sit above what a full run with its writes needs. An administrator sets them (`ws_keeper_context_save()`); no screen yet.
- The call over a ceiling is not made and marks the run, which ends as at its ceiling of tokens (`site-keeper-allowance.md`); a run that uses exactly its ceiling is not cut. The site's sentence on the cut stands in the report unjudged (`ws_keeper_words_said()`, PR 22711).
- Owner (2026-12-30): a run takes at most 300,000 tokens by default (`WS_KEEPER_RUN_TOKENS`). Test site: 139 runs that proposed an article took 121,890 on average, 203,183 at most, the second check included; a small site is not measured.

## When is a cut run a failed one?
- Architect (2026-12-27): one rule for tokens, records and calls: a cut run failed only when it did not move on, by the numbers the site wrote down, never by what the keeper says.
- `ws_keeper_moved_on()`: it opened a record the run before had not opened. The first cut run is no failure.
- Architect (2026-12-27): an act written that the run before had not written counts too. Not built: no list keeps an act from being done twice yet, and a new record made twice would count. Until then a duty that only writes new things and is cut three days in a row is paused.

## What does the plan show for a duty over a list?
- `ws_keeper_tokens_guess()` (`site_keeper_plan.php`), the least the plan's figure falls to: `WS_KEEPER_RECORD_TOKENS` (2,500) for each record of what the duty reads, at most as many as a run opens, never under the duty's row in `ws_keeper_ready_tokens()`, else `WS_KEEPER_DUTY_TOKENS` (45,000), nor over a run's tokens: 125,000 at most by default. A duty an event wakes keeps the least. The same figure makes the run's ceiling (`site-keeper-allowance.md`).
- 2,500 is an order at 30 records a run (sandbox); a real provider replaces it.

## May the assistant's own figure stand under the site's? (#22551)
- No. The assistant cannot know what the site sends along with each turn (its instructions, the tools, the notebook), and all of it counts. `ws_keeper_duty_check()` takes the larger of its figure and `ws_keeper_tokens_guess()`. Symptom before: a guess of 2,000 made a ceiling of 6,000, so a ready duty was cut in its first run.
- A plan allowed before keeps its low figure in its flow; `ws_keeper_run_ceiling()` counts it as 45,000, so nobody allows it again.
- A whole run at one call a turn (sandbox, stand-in, 3.5 bytes a token, confirmed 1, 2026-12-28): security 37,890, site 32,861, seven comments 41,970, eight orders 77,577, by hand 37,908.
- A real model (dev site, 2026-12-28): one whole security run 41,350, 4 requests. So the least is 45,000 (architect); a duty measured since gets its own row.
- 4 KB of notebook add 11,000 to a run of ten turns, 14 KB 38,000.

## What was measured?
- A run that opens and changes each record met 60 calls at 33 records and 80 at 44; with the box's 20 changes a full run is 71 calls (confirmed 2, 2026-12-27).
- Tokens a record (sandbox, no real provider): an order opened 2,100 at 10 records a run, 2,600 at 30, 3,000 at 40, five opened a turn, as each turn sends the talk again; a product opened and changed 5,600 at 10, 7,800 at 20 (confirmed 2, 2026-12-27).
- On a sandbox with a scripted model (confirmed 1, 2026-12-27): a duty over 5,000 orders ended at 50 records and 51 calls, about 75,000 tokens at nine opened a turn; a small duty's 31st day read as much as its first.

Tests: `tests/site_keeper_context_test.php`, `tests/site_keeper_plan_test.php`.
Related: docs/memory/workspace/site-keeper-reads.md, docs/memory/workspace/site-keeper-plan.md
