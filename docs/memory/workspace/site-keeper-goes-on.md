---
name: site-keeper-goes-on
description: A Site keeper's run has 40 turns of the model, a cut run says which ceiling cut it, the next run goes on in the list where it stopped, and a duty cut twice at the same place is named
---

## How many turns has a run?
- 40, the last one its answer (`WS_KEEPER_TURNS`, `ws_keeper_turns()`), a rehearsal of a duty too. Architect (2026-12-28): the keeper alone; every other job keeps 12 (`WS_ASSIST_STEPS_SINGLE`), a record of a list 6. Tokens, records, calls and time are the ceilings a working run meets.
- Symptom before: one product opened a turn, cut at 12 of 29, the same 12 every day, outcome "partial", its reason "Pinegrap AI could not finish the answer", no mail.
- The time stays 30 minutes for the whole run, and a turn's own wait begins anew at each turn; at 45 s a turn the time cuts before the turns do.

## What does a cut run say?
- Every `stopped` line of a keeper's job has where it stood (`ws_keeper_cut_line()`), so the run's page says "It stopped at its ceiling of 40 turns." and what it had opened. A last turn with no words has that as its reason too, never that an assistant failed.
- The summary names the ceiling of records or calls as itself (`ceiling:records`); before it said "tokens" for all three.
- A run cut at its turns fails and pauses by the rule of the other ceilings: only when it did not move on (`site-keeper-ceilings.md`).

## Where does the next run go on?
- `ws_keeper_pass()` reads it from the jobs' rows, no column: the records opened by the runs before that were cut, back to the last run that ended by itself and set no wake of its own. That one closes the list, and the next run begins it anew. Other words of the duty close it too, and a record opened with no change left is not done (`site-keeper-carry-refused.md`).
- A failed run is passed over; a run for an event or a single wake looks at one matter and does not count where the duty has a wake by the clock, but for the site's own wake after a cut run (`site-keeper-carried-on.md`).
- A person's order ("Tell the keeper") neither goes on nor counts, nor is it one of the two cut runs below; "Run now" does the duty's own work and counts.
- `config.keeper.last` holds what the last turn opened: the run was cut before it could act on it, so the next one begins there. When one turn opened everything, only its last record counts as not done, or the list would not move on.
- The first message names the numbers (200 at most). In a list the rows carry `opened_before`, and `ws_keeper_list_read_on()` passes over pages that hold nothing else, 25 in one call, so a long list costs no turns again. A search has ten rows and no next page: it is told to go on with `read_site`.
- An application agent of the keeper reads by the API: it is told the numbers, its lists are not marked.

## When is a duty named as not moving on?
- Its last two runs were cut at the same record, or both opened none (`ws_keeper_cut_twice()`): a line in the summary mail and in the channel's digest, with the ceiling that cut the last one. A pause and the day's share are no such place.

## What was tried?
- Sandbox, the real runner with a stand-in model that opens one product a turn, 95 products, the clock moved (confirmed 1, 2026-12-28): 31, 31, 31 and 5 opened on four days, none left out, one read again at each seam, the fifth day began anew; 42,000 tokens a run at 1,050 a turn. A model that opened the same product for ever was cut on two days with the turns as its reason, and named.

Tests: `tests/site_keeper_goes_on_test.php`, `tests/site_keeper_context_test.php`.
Related: docs/memory/workspace/site-keeper-allowance.md, docs/memory/workspace/site-keeper-ceilings.md, docs/memory/plans/site-keeper-context.md
