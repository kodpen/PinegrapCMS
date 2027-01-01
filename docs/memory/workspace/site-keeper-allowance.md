---
name: site-keeper-allowance
description: The Site keeper's allowance (site_keeper_allowance.php): its share of the day, a run's token ceiling, when a duty waits, what counts as a failed run and pauses a duty, which mail tells it
---

## What may it spend a day?
- `ws_keeper_allowance($keeper, $now)` is the one reading: share, base, day, used, left. The share is `ws_site_keepers.share` (30 %); "tokens a day" (1,000,000) and "tokens a run" (300,000, Owner 2026-12-30: `site-keeper-ceilings.md`) are the `config_text` row `ws_site_keeper_allowance`.
- Architect (2026-12-27): the share is always taken from a number: Pinegrap AI's daily limit; a connected assistant's monthly limit / 30, or what its month has left when that is less; else the setting. With Pinegrap AI the licence's extra allowance for the keeper is added to the share, and a spent shared day does not stop it while that lasts (`site-keeper-gateway-mark.md`). An allowance that cannot be read is no run, not one without a limit.
- Architect (2026-12-27): the day turns where the flows' share turns, at the site's midnight. The licence's figure is read anew at each start.
- Architect (2026-12-27): two shares beside each other, 30 % and the flows' 50 % (`ai_share`): the keeper is neither counted in that one nor stopped by it.

## On whom does it count?
- On nobody: its requests carry `requested_by = PG_SITE_KEEPER_ID` and a job. What a person asks on its card is left out of its share too.

## When does a duty wait?
- `ws_keeper_start_waits()` in `ws_flow_anchor_start()`: its assistant unfit (`site-keeper-alone.md`), licence not valid, allowance unread or used up, or less left of the day than the duty's own figure (`tokens_run`). The start reads "skipped", no run is written, nothing failed.
- One mail a day for each reason (`ws_keeper_tell_now()`).

## What cuts a run?
- `ws_keeper_job_stop()`, asked before each turn, tool call and write: `paused`, `ceiling`, `share`. A write costs no tokens: `ceiling` and `share` hold only a change the second check has not read (`ws_keeper_stop_holds()`). Other stops, the ceilings of records and calls too, hold each; it waits for a person, the stop named in its `not_applied` line. A turn that fails because of it gives the stop as its reason (PR 22711).
- Architect (2026-12-27): the ceiling is three times `tokens_run`, at most "tokens a run", never below `tokens_run`. A lower figure than 45,000 counts as 45,000 here. `tokens_run` stays the estimate, and "fits the day" is worked out with it.
- A turn or a check that no longer fits is not begun: `site-keeper-step-room.md`.
- The log's `stopped` line keeps where it stood; how the next run goes on: `site-keeper-goes-on.md`.

## What pauses a duty?
- Three failed runs in a row, that duty alone: inbox and mail, `ws_keeper_run_ended()`. `ws_keeper_duty_resume()` lets it go on; until then its flow stays paused. Marks: the row `ws_site_keeper_stops`.
- Architect (2026-12-27): a run cut by its own ceiling is a failure when it did not move on (`site-keeper-ceilings.md`); one the day, the allowance or a pause cut is a wait and changes no count, as does a run skipped because the job before still held the box. Nor does one nobody answered (`site-keeper-silent.md`) or an order (`site-keeper-person.md`). A run counts when it ends, so after its open proposals were decided.

## What is left for later steps?
- SK4: the daily count of tier 3 changes. SK5: a job that only waits for a person no longer holds its duty (until then the next runs are skipped), a failed security test, a changed model with no passed test, the count of mails to customers. SK6: a start by an event while the share is used up is lost; its wake has to be kept.

## What was tried?
- Sandbox, stand-in provider (confirmed 1, 2026-12-27): a run cut at its ceiling, a used-up share with one mail, the next day, a pause in mid-run, three cut runs.

Tests: `tests/site_keeper_allowance_test.php`.
Related: docs/memory/workspace/site-keeper-duties.md, docs/memory/workspace/site-keeper-report.md, docs/memory/workspace/site-keeper-summary.md
