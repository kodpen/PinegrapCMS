---
name: keeper-run-cut-taken-up
description: A Site keeper's run that is cut between the model's answer and the check of its changes is taken up once by a later tick, without asking the model again (ws_keeper_cut_take_up(), #PRNUM)
---

## What happened to a run that was cut after its answer?
- The changes are stored and the request is marked answered before `ws_assist_answered()` goes over them. A PHP process that ended in between left the changes as proposals: nobody checked or wrote them, the run had no sentence, and the hourly look only set the job to waiting.

## What happens now?
- `ws_scheduled_run()` calls `ws_keeper_cut_take_up()` (`site_keeper_held.php`) right after the held changes. Ten minutes after the last sign of life, and for a day, it goes on through `ws_assist_answered()` from the first change that was not gone over. The answer is not asked for again. A second check that was never asked is asked then, as it always would have been.
- Each guard of the keeper is asked anew and decides as before; what a guard refuses stays a proposal.

## How does it tell a cut run from one that waits?
- `ws_keeper_cut_from()`: a pending change without a "proposed" line in the job's log, no `said` in its config, or `said` on a job that still runs and looks at nothing. A "second_asked" line that names one of its changes: not cut. A log that lost its first lines counts no line as missing.

## Why is nothing done twice?
- The request's id goes into `taken_up` in the job's config by compare and swap before anything else, so two ticks or a second cut take it up no more. A change that was written is not pending any more, and `ws_keeper_made_already()` stands before a new record.

## What is left alone?
- A rehearsal, a person's talk on the card, a second check's own request, a job whose connected model is gone, the daily digest (its words would be posted twice), and everything while the software is updated.
- A cut between the storing of the changes and the mark "answered": the request stays open, is carried on and pays one more step of the model. The doubles are kept out by `ws_keeper_rows_kept()`.

Tests: `tests/site_keeper_second_test.php`.

Related: docs/memory/workspace/site-keeper-second.md, docs/memory/workspace/site-keeper-overview.md
