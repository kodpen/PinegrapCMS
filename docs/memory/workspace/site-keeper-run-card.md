---
name: site-keeper-run-card
description: When a run of the Site keeper posts its work card (site_keeper_run_card.php): late, once there is something on it; none for a run that changed, proposed and found nothing
---

## Does an hourly duty that found nothing post a card?
- No (`decisions-made-product-444.md`): a run that changed, proposed and found nothing posts none. It stands in "Latest runs" and is counted in the summary. A run that failed, was cut or was stopped always posts. Symptom before: an hourly duty wrote 24 cards a day of "Nothing to do" and rang the channel's members each time.

## How does the site know that a run found nothing?
- Two things together (`ws_keeper_card_none()`): the outcome is `nothing`, which the site counts itself, and the closing answer's field `found` is a plain `false` (`ws_keeper_found_tools()`). An answer without the field, or with `tell` true, found something: its card stays. No sentence of the answer is read.
- `ws_keeper_found_keep()` writes `found` in the job's config before `ws_ai_deliver()`, as the job ends in there.

## When is the card posted?
- Late, never taken away again: a card that is posted at the start and removed has rung already. `ws_keeper_card_post()` posts it once: before the run's first changes are stored (each change names its card's message), when the job waits for a decision, at its end, at a stop and at a start that failed. Until then the run shows in "Latest runs" alone.
- That the assistant may write in the report channel is still asked at the start, and a no fails the job there.
- At the start: a run a person asked for ("Run now", "Tell the keeper"; `asked_by` in the job's config), as somebody waits for its answer, also for "nothing found"; a trial, a flow of a person, and an assistant outside the site (Claude, an agent), whose answer has no such field and whose proposals come while it works.

## What was tried?
- Sandbox, stand-in provider, moved clock (confirmed 1, 2026-12-28): six duties that found nothing left no message, the same with `found` true one card each, a proposal on its card, a failed run its card.

Tests: `tests/site_keeper_run_card_test.php`.
Related: docs/memory/workspace/site-keeper-tell.md, docs/memory/workspace/keeper-run-words.md, docs/memory/workspace/workspace-flows-assist-limits.md
