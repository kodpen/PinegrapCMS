---
name: site-keeper-person
description: What a person asks of the Site keeper (site_keeper_person.php): "Run now" on a duty and "Tell the keeper", whom the tokens count on, what refuses it
---

## How does a person start a duty?
- `ws_keeper_run_for($viewer, $key, $order, $token, $now)`, an administrator alone: a start of the duty's own flow through its start box's row. With an empty order the duty's text runs ("Run now"), else the person's words, at most 2,000 characters ("Tell the keeper"), and never more than that duty is allowed. The same token finds the run it made.
- The canvas's Run now (`ws_flow_run_now()`) still refuses a duty: `ws_flow_access()` answers nothing for it.
- Refused in a sentence: paused, not allowed any more, at work already, the assistant's own allowance used up, an update under way. Of two presses at one moment the second hears "at work already".

## Whose tokens are they?
- Owner (2026-12-27): what a signed-in person asks counts on that person. The keeper stays who acts, as the rights are the permission's; only the count moves. The request carries `person:<id>` in `mcp_task_note` (`ws_keeper_person_mark()`): `ws_keeper_spent()` leaves it out of the keeper's share, "Use by person" gives it to them. The second check of such a run carries it too, and an application agent's estimate leaves such a job out (`asked_by` of its config).
- The mark counts on the keeper's rows alone, as an MCP server writes that column too.
- The share of the day neither holds such a run nor cuts it (`ws_keeper_job_stop()`); the licence's or the key's own limit does, without a mail.

## What does the run know?
- The order takes the place of the duty's text in the job's instruction (`ws_keeper_box_told()`), and of nothing else: areas, limits and guards are the duty's. An order to the duty "Daily digest" writes no digest.
- Beside it the run reads that a person asked for this now, with the day and without the name (`ws_keeper_order_said()`), on the site's own way and on Claude Code's. "Run now" adds no line.
- Its context has `by_hand` (who pressed) and `told`; `ws_keeper_asked_by($job)` and `ws_keeper_order_of($job)` read them. Its key is `manual:…`. The context is emptied with what a removed keeper leaves. A run for an order looked at one matter, so the next run counts what changed from the run before it (`ws_keeper_last_look()`).

## Does an order count as a failure of the duty?
- No, and it is no success either: a failed order adds nothing to the three failures in a row that pause a duty, and one that went well does not end their row (`ws_keeper_run_ended()`). It says nothing of the duty's own work. "Run now" does that work, so it counts. Symptom before: three failed orders paused the duty, and one good order hid a duty that kept failing.
- A single wake the order's run set (`set_wake`) belongs to the order, and so does the next one it sets (`ws_keeper_for_order()`). It is asked by the run and not by its job: a run may fail before it has one ("Assistant jobs" turned off).
- A failed order is still told at once where the duty tells at once, and one the assistant did not answer still counts for the outage (`site-keeper-silent.md`).

Tests: `tests/site_keeper_person_test.php`, `tests/assistant_use_by_person_test.php`.
Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/assistant-use-what-counts.md
