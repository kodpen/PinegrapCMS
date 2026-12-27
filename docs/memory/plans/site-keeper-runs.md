---
name: site-keeper-runs
description: Site keeper, its wakes (repeating by permission, single ones by itself), the site's allowance and the keeper's share of it, the brakes, the run log and the e-mail report
---

## How does it wake?
- Owner (2026-12-27): a repeating wake is set with the person's permission; a single wake at a set time the keeper sets by itself.
- Repeating: each duty's rhythm stands in the plan the person allowed (every N minutes, daily or weekly at a time, or a site event: a new order, an alert, a form). The keeper may propose another rhythm; it starts when a person allows it.
- Single: the tool `set_wake` (a time, the duty, a note of up to 500 characters saying what it will look at). Defaults: 5 minutes to 90 days ahead, 20 waiting at most, one for the same matter. The screen lists them under "Waiting wakes", each removable.
- A wake carries what it planned: the duty's text, the wake's note, the duty's notebook page, what changed since the last run.
- `job.php` makes the wakes as it makes an agent's (`workspace/agent-wakes.md`): one run at a time, no pile-up; a missed wake runs once, not once for each tick it missed.

## Whose allowance does it spend?
- Owner (2026-12-27): the site's, never that of the person who set it up. A run its own wake started counts on nobody in "Use by person" (`workspace/assistant-use-what-counts.md`).
- Pinegrap AI: the licence's daily counter (`workspace/workspace-ai-token-counter.md`). A connected assistant: its own key, counted in tokens the same way. Owner (2026-12-27): a site may run a keeper on a connected key alone.
- Owner (2026-12-27): the keeper has a share of the day, 30 % by default and a setting, so people's own work is not starved, and each duty a ceiling a run (`site-keeper-run-limits.md`). When the share ends it stops until the day turns and mails once.
- A duty that would not fit the day is said in the plan before it is allowed, with the keeper's own estimate.

## What stops it?
- "Pause" on the screen, and a link in every mail that opens the screen after sign-in. A stop is read before each tool call and each write.
- A duty that failed three runs in a row pauses and is reported; the other duties go on. A cut run is not always a failed one.
- A daily count of tier 3 changes (default 10) and of mails to customers; the box's hourly and depth brakes hold.
- A failed security test, a changed model with no passed test, an ended licence or allowance: no run, one mail.

## What does it leave behind?
- A line a run under "Runs": when, the duty, what woke it, what it read, what it changed, what it did not do and why, tokens, the result.
- Every change is a row of the journal `ws_ai_changes` marked as the keeper's, with Undo for 7 days where the kind allows, and "Undo this run".
- A card in the Workspace for what a person should see.

## How does it tell the owner?
- At once for the unusual: a mail to the report addresses with what it saw, what it did and what waits for a person. The same matter is mailed once a day at most (the operations alerts' rule).
- A summary, daily or weekly as chosen: runs, changes, what was not done, the allowance used, the notebook's size.
- Channels are a list: e-mail first, a Workspace message and the panel's notifications beside it; a later channel (SMS, a messenger) is one more row, not a new design.
- A mail carries no customer's personal data: the record's number and a link that needs sign-in.

## How does it start, and what if it falls silent?
- Owner (2026-12-27, the architect's proposal taken): "Try for a week first" on the permission step, on by default. In that week it changes nothing and mails "what I would have done"; it ends by itself after 7 days with one mail the day before, so the permission stays one.
- The site, not the keeper, watches the keeper: a due wake that did not run within twice its rhythm (6 hours at least) raises an operations alert to the administrators.
