---
name: site-keeper-removed
description: What a removed Site keeper leaves (site_keeper_removed.php): duties, permission history, notebook and run log read for 30 days, Download, "Keep the notebook" for a new keeper, what the sweep deletes
---

## What is known of a removal?
- The day and the person: `ended_at` and `updated_by` of its row in `ws_site_keepers`. Every other write of that table asks `living = 1`, so they stay as the removal wrote them; a test holds that. No column or setting was added for it.

## Who reads what is left, and how long?
- An administrator, 30 days (`WS_KEEPER_REMOVED_KEPT`), also where the keeper is no longer offered: `ws_keeper_removed_list()`, `ws_keeper_removed()` (duties with what each was allowed, history, notebook) and `ws_keeper_removed_runs()` (50 a time, the newest first). No screen draws them yet (SK14d).
- The notebook is the lines that stood at the removal, not those the upkeep had taken out before.
- A run's log names a record by kind and number; titles, questions, answers, notes, summaries and error texts are left out, as they may be a customer's words.

## What is the file of "Download"?
- `ws_keeper_removed_file()` gives a name and one UTF-8 text in the panel's language; the caller sends it. It leaves the site, so it also leaves out the report addresses and the notebook's lines written after words from outside, and says how many lines. The newest 2,000 runs; the count of older ones is said.

## How does a new keeper get the notebook?
- It starts with an empty one. `ws_keeper_notebook_keep()`, for an administrator once the new keeper is set up and while the 30 days run, writes the row `ws_site_keeper_kept` of `config_text` (the new keeper's number and the second its lines count from), which `ws_keeper_lines_from()` reads. The lines keep their day, their mark of words from outside and their lessons.
- Refused when a page would pass its size: no line goes silently.
- A page is read by the duty of the same key, and a new duty gets a random key. So the set-up has to offer the removed keeper's duties with their old keys (`ws_keeper_removed()` gives them); the page of a duty not taken over goes with the weekly upkeep.
- From then on the lines are the new keeper's: the removed one shows none, and its end deletes none of them.

## What is deleted after 30 days?
- `ws_keeper_removed_sweep()` in `workspace_recurring_job.php`, with the Workspace switched off too, 500 runs a pass; the keeper's own row goes last, so the next pass goes on where one ended.
- The words: permission and report; the log, settings and summaries of its runs with their records and requests; every version of its duties' flows, the names of their wakes (one hidden row each) and what each start said; the notes of its single wakes, where `ws_site_keeper_wakes` is there; the questions an application agent was asked for its plan; the notebook.
- Their flow runs and the starts by event hold the event's words and go by their own sweeps, 30 days after they ended (`WS_FLOW_RUNS_KEEP`); a removal ends them.
- The rows stay, emptied, with number, times, state and figures: a change is undone through its run's row, and no reader has ever met a run that is gone. They are to leave with the run log's own 180 days (`plans/site-keeper-lifecycle.md`); nothing deletes a run by that rule yet.
- Not deleted: the changes it made (the journal), its cards in the channel, the Site Log, its mails.

## What happens in between?
- An erasure of a person's data cleans the runs' logs and records as for any assistant's job; the notebook it only lists (`ws_keeper_notebook`). It does not look into the permission's text, of a living keeper either.
- A deleted assistant changes none of these rows; its name reads "AI assistant" then.

Tests: `tests/site_keeper_removed_test.php`.
Related: docs/memory/workspace/site-keeper-row.md, docs/memory/workspace/site-keeper-notebook.md, docs/memory/workspace/site-keeper-upkeep.md
