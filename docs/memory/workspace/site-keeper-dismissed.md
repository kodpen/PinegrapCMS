---
name: site-keeper-dismissed
description: What a person's "Dismiss" of a proposal means to the Site keeper (site_keeper_dismissed.php): a lesson line, the field only proposed, the value and an article's subject not proposed again
---

## What does a "no" hold?
- Architect (2026-12-28): a person's Dismiss holds as an Undo does. One line a run and kind of change on the duty's page ("Turned down by a person before: …"), and the keeper writes that field of that record by itself again only after a person applied one of its proposals for it (`ws_keeper_dismissed_holds()`, code `dismissed` in `ws_keeper_apply_why()`). Symptom before: a description turned down in the trial week was written a week later without asking (#22743).
- The value turned down is not proposed again; another value waits on a card. Of a proposal with several fields only those turned down are left out (`ws_keeper_dismissed_row()` in `ws_keeper_rows_kept()`). The run's record says "Not done: a person turned the same proposal down before".
- A new article or page: the "no" holds its subject, by the comparison of `site_keeper_twins.php`, asked when the run proposes (`ws_keeper_dismissed_twin_refused()`). The run is told that somebody said no, never the title. Any other new record: the same values are not proposed again.
- A field that holds a whole set (a form's `answers`, prices by market) is read entry by entry: a "no" to one answer holds that answer, never the others, and the date the site fills in at a publication (`filled`) is no part of it, nor is the cost the site works out for a duty's rhythm.
- A page's design stands in `design_proposals`, so "Mend the pages" asks `ws_keeper_dismissed_designs()`: the next design of that page waits on its card, the same one is not proposed again ("A person turned the same design down before."). A stale one a person clears away is no "no".

## What does it not do?
- It does not count towards the pause of a kind of change (`ws_keeper_paused_of()` leaves out a line with the mark `no`): that stays for work done alone and taken back. A person who is asked and says no is the trial week working.
- The value is read from the change's own row and never copied into the notebook.

## What is no "no"?
- A card nobody answered, one closed by the end of its run, one that went stale or that a newer proposal replaced: `dismissed` with `decided_by` 0. "Dismiss all" is a person's no for each card.

## How does it end?
- An administrator deletes the line in "Notebook": every proposal of that run and kind is free again (`ws_keeper_dismissed_stand()`). A person who applies a later proposal frees its fields alone.
- The line of a removed duty stays on its page, so the "no" goes on for the other duties.

Tests: `tests/site_keeper_dismissed_test.php`.
Related: docs/memory/workspace/site-keeper-upkeep.md, docs/memory/workspace/site-keeper-alone.md, docs/memory/workspace/site-keeper-waiting.md
