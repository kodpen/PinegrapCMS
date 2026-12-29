---
name: site-keeper-carry-refused
description: When the site does not go on with a Site keeper's run a ceiling cut (ws_keeper_carry_may()): "Stop all", an undone run, no change left today, other words of the duty
---

## When is a cut run not gone on with?
- `ws_keeper_carry_may()`, asked as the wake is written and again as it starts; a waiting wake it refuses is removed.
- A person stopped it: any `stopped` line of the log with why `person`, whatever ceiling its last turn passes before or after.
- A person pressed "Undo this run", also while it still worked (`config.keeper.undone`).
- The site's "Changes a day" are used up, for a duty that proposes or changes something (`ws_keeper_changes_left()`). A duty that only looks is gone on with.
- The duty's words are not those the run was told (`config.keeper_run.words`, a mark of the text; a run without one counts as told).

## What does "Stop all" do to a run that waits to go on?
- Site Settings' "Stop all" is the only Stop of a run by the clock. After the jobs `ws_assist_site_stop_all()` removes every waiting wake of the site's (`ws_site_keeper_carries_remove()`); the wakes a run set itself stay.
- The button is there while such a wake waits, though no job is open; with no job stopped the notice says that the Site keeper does not go on with the run.
- Symptom before: the next run started about five minutes after "Stop all".

## What do other words of a duty do to its list?
- They begin it anew at the duty's own next time: `ws_keeper_pass()` ends at a run told other words, so nothing done under the old ones counts as done.
- The runs before are no measure for the first one either: it moved on when it opened any record (`ws_keeper_moved_on()`), and is not "cut at the same place" (`ws_keeper_cut_twice()`). Else it opened the same first records as the old one and was not gone on with (sandbox, 2026-12-29).

## What does "Undo this run" do to the list?
- The same as other words: `ws_keeper_pass()` ends at the undone run (`ws_keeper_run_of_list()`), so the next run at the duty's own time opens its records again, and is not measured by it.
- A later run that had carried the undone one on keeps its own wake and its own records: undoing one run stops no other, "Stop all" does. The run after it opens the undone one's records again.
- Symptom before: the records whose changes a person took back were passed over until the list had gone round.

## Is a record done that was opened with no change left?
- No. `config.keeper.shut` holds what was first opened while the run could propose nothing, until it is opened again with a change left. `ws_keeper_run_done()` leaves it open for the next run, and `ws_keeper_moved_on()` does not hold it against that run.
- Symptom before: ten runs in a row on a used-up day marked 22 of 33 records done without a change.

Tests: `tests/site_keeper_carry_on_test.php`, `tests/site_keeper_goes_on_test.php`, `tests/site_keeper_context_test.php`.
Related: docs/memory/workspace/site-keeper-carried-on.md, docs/memory/workspace/workspace-flows-assist-stop.md
