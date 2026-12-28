---
name: site-keeper-page-mending-mend
description: How "Mend the pages" writes a page's design by itself: what is asked first, the second check, the "Not done" line, Take back, and the look back by the hourly job after five whole days
---

## Why does a design not pass ws_keeper_apply()?
- It is a row of `design_proposals`, no change of the catalogue. `site_keeper_mend.php` asks the same questions for it: `ws_keeper_mend_held()` before the second check and again before the write.
- Asked: the run and the keeper still work, the assistant is tested, the page is the one `read_stuck_pages` gave this run, a cause was named for it, it is no page that is never touched, no earlier mend of it closes it, the trial week, words from outside, the page open in the Studio, the Content rules.

## Who writes it?
- The keeper, as its run: the Site Log says "Site keeper, run N, permission N" and `decided_by` is its number. Its account keeps the viewer's role; `ws_keeper_designer()` hands the page functions alone a viewer with the Designer role, while the stored permission of this duty holds `page_design`.

## What does the second check read?
- The design by a number of its own, 3000000000 and its id (`ws_keeper_design_number()`), as the check reads changes by `#<number>`: the operations and the causes named for the page, not the assistant's own reason.

## What when it may not be written?
- One "Not done" line with the reason (`not_done`, `why` `design`), and the proposal is closed: no card, no waiting run. So too for a design that could not be kept and for a save that failed.
- In the trial week and after words from outside it stays on its card, as the keeper's other changes do.

## How is it undone?
- Restore point: `before_tree` of the proposal and the page's own version. A person takes it back from the run's record for 7 days, while nobody saved the page since.

## When is it looked back at?
- `workspace_recurring_job.php` calls `ws_keeper_mends_look()`: once the five whole days after the mend are over, so on day 6, still inside the 7 days of Take back. The site does it, not a wake of the assistant: it costs no tokens and nothing the assistant reads can talk it out of it. Nothing is looked at while the keeper is paused.
- Not helped: the page as it was, a line in the duty's notebook, a task for the administrators. A page saved since stays, and the task says so. A page open in the Studio then is left for the next hour's look. The summary counts "Mends looked back at".
- What is kept: `ws_site_keeper_mends` in `config_text`, 40 at most, with the counts of the elements it was made for.
- A page rests until its mend was looked back at. Two that did not help, or one a person took back, close it to this duty.

## Which lines does the record leave out?
- "Not done" for a page `read_record` refused and the run then read with `read_page` (`ws_keeper_lines_read_after_all()`); it stays for a page never read.

Tests: `tests/site_keeper_mend_test.php`. Tried on a sandbox with a job row made by hand and a stand-in verdict: a write, each refusal, the look back and Take back (confirmed 1, 2026-12-28); no real assistant was asked.
Related: docs/memory/workspace/site-keeper-page-mending-rules.md, docs/memory/workspace/site-keeper-page-design.md
