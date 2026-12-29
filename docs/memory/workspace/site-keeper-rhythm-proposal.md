---
name: site-keeper-rhythm-proposal
description: The Site keeper proposes another rhythm for a duty of its own (site_keeper_rhythm.php, kind keeper_rhythm, tool propose_rhythm); a card with both costs, set by an administrator's press alone
---

## How does the keeper ask for another rhythm?
- A run calls `propose_rhythm` (repeat, every, time, days, day, reason). The site turns it into `propose_change` of the kind `keeper_rhythm` and names the run's own duty itself; the record is the duty's flow. Another duty, a chain or a job that is not the keeper's is refused.
- An administrator's own talk with an assistant uses the same kind: without an id it is told the duties with their ids and rhythms. The keeper has no talk of its own; a reply under its card is no order (`site-keeper-tell.md`).
- An outside agent reads `rhythm`, the flow's id, in `GET /workspace/agent-keeper/duties` (0 where the duty does not run) and proposes with it.
- Every part is held to its bounds and nothing is put in for a missing one, but the hour, which stays as it is. The duty's events stay; a call that names events alone is refused, as it would take the times away.

## What does the card say?
- The rhythm of now and the new one, and what each costs: `ws_keeper_rhythm_cost()`, by the plan's own estimate (`ws_keeper_plan_estimate()`). A duty that starts no run when it finds nothing has two ends, from 0.
- The row of the work card says it in one line (`ws_keeper_rhythm_told()`); "See the difference" shows both sides of each.
- A warning where the new one needs more than is left of the keeper's share of the day, and one where the run had read words from outside (`outside` in the snapshot). The reason is plain text, up to 300 characters, under the rule of a notebook's line (`ws_keeper_line_refusal()`).
- Only administrators see its values; the decision in the channel says "Rhythm" and gives no value.

## Who sets it?
- Architect (2026-12-28): a person's press alone, never the keeper by itself, under no permission and in no setting. The kind is `person_only`, and the job's level for it is never above `propose` (`ws_keeper_rhythm_level()`).
- "Approve all" leaves it on its row, as every kind that only a person presses (`ws_assist_decide_all_takes()`).
- A job's change is written in the name the job runs under, here the keeper. `ws_keeper_rhythm_pressed()` holds who pressed while `ws_assist_decide_apply()` writes, and the writer asks that person's right. Without it every press failed with "Only an administrator sets up or changes the Site keeper."
- The write goes the way of "Change": `ws_keeper_propose()`, then `ws_keeper_allow()`, so the flow gets a new version and its next time.

## What if the duty changed meanwhile?
- The value keeps a mark of the rest of the duty (`ws_keeper_rhythm_mark()`): another rhythm or other words set by a person make the card stale. A change of another duty does not.
- A paused duty or keeper: refused, and the card waits. Its approval is asked for again (`ws_assist_pictures_wait()`), else the second press said "You have already approved this change."
- A removed duty: refused as stale. There is no Undo; "Change" sets it back.

Tests: `tests/site_keeper_rhythm_test.php`.
Related: docs/memory/workspace/site-keeper-single-wakes.md, docs/memory/workspace/keeper-running-screen.md
