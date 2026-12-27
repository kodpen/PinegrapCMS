---
name: site-keeper-notebook-wakes
description: Site keeper, ruled on 2026-12-27 for SK6 and SK10: the site cleans the notebook with no model run, and how repeating, event and single wakes are kept
---

## Who cleans the notebook?
- Architect (2026-12-27): the site, with no model run; it replaces "upkeep is a duty every keeper has". Weekly in the hourly job, and at once when a page passes 80 %. It drops repeats, what a newer line on the same matter replaced, what waits for a closed or gone record, and the pages of removed duties.
- Why: a model reading every page at once would carry one duty's words into another's, a planted order could talk it into dropping a lesson, and the site's pass costs none of the share.
- Merging by meaning stays with each duty's run on its own page. Every run is told how full its page is and why that matters, a full page or not: that sentence keeps the owner's "gerektiğinde bellek temizliği yapmanın önemli olduğunu bilecek".
- A lesson is dropped only by a person, on the keeper's screen.
- A page still over its limit loses nothing silently: no new line is written there and the summary names the duty.
- What a person sees: no card among the duties, a line in the summary with how much was cleaned, and "Removed lines" for 30 days, each put back with one press; after that they are gone, and the screen says so.
- The common page is written only by a run that knew no words from outside and whose duty names no orders or contacts. A line is a row of the memory's own table with the keeper's number: no schema.

## Where do a duty's own wakes stand?
- Its repeating and event wakes are hidden rows of `ws_scheduled_actions` with the duty's flow, so the flows' engine keeps the time, hears the event and runs a missed one once.
- `ws_flow_anchor()` takes the lowest id of a flow as the row a publish rewrites: the start box's row stays that one, and no publish, pause or cancel leaves an extra row running or rewrites it. A test holds a duty of three rows through publish, pause, resume, a narrowed permission and the keeper's removal.
- Only a flow owned by the keeper's number holds more than one row; a person's flow keeps its one start box. No list and no count shows the extra rows.

## How is a single wake kept?
- `ws_site_keeper_wakes`, the single wakes alone (`workflow/decisions-made-schema-133.md`).
- `chain` is written by the site, never by the model: 0 for a wake set by a run of the duty's own wake, one more than the taken wake's for one set by a single wake's run. The limit by the chain's length is one read.
- `living` goes NULL when the wake is taken, in the same UPDATE as the status with `WHERE status = 'waiting'`; the affected row decides who took it. So a wake runs once at most, and its run can set the next one for the same matter.
- A taken wake whose run never ended is closed as dropped with its reason under "Runs", never taken again by itself.
- `matter` is the md5 of the duty's key and the name as the site normalised it (trimmed, lower case, spaces folded).
- A removed duty, a duty the narrowed permission no longer holds and an ended keeper turn their waiting wakes to dropped in the same transaction. A pause keeps them and takes none; at resume a wake more than a day overdue is dropped, and the summary gives the count.
- The note keeps the notebook's rule on what may be written about a person; ended rows are swept after 90 days.

Related: docs/memory/plans/site-keeper-runs.md, docs/memory/plans/site-keeper-run-limits.md
