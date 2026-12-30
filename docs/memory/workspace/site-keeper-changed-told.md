---
name: site-keeper-changed-told
description: Every change the Site keeper applied by itself is told by the site (site_keeper_changed_told.php): one mail a run, at once or in the summary, what a line says, what cannot be told waits
---

## Why does the code tell it?
- Architect (2026-12-29): the code tells every change the keeper applied by itself, not pages and publications alone. Before, a run whose closing answer said no `tell` could close a product or change a stock count and nobody heard of it.

## When does the mail go?
- When the run has come to rest: no request of the job open, every publication looked at. `ws_keeper_run_told()` gathers what was published, the pages and every other change into one mail; `ws_keeper_run_sweep()` does it from the general job for a run that was stopped or failed.
- At once unless the person chose the summary, and always at once after words from outside. `ws_keeper_own_told()` (`site_keeper_publish.php`) decides it for all of them; there is no second copy of the rule.
- Told once: the changes' numbers are kept in the job's config (`keeper_told`; `keeper_pages_told` of an older run is read too), for the summary as well, so a later change of the choice mails nothing old.

## And when the run's own answer says `tell`?
- Its mail leaves out every change applied alone and is not sent while it has nothing else to say; what waits for a person then stands in the one mail. A run that also saw something (`saw`) sends that at once, and its changes follow in their own mail: two mails, nothing in both.

## Which kinds may be applied alone?
- Those of `ws_assist_area_rows()`, the permission's own list, and a deletion. `ws_keeper_can_tell()` asks whether a line can be made: a kind with a name and an action with a word (`ws_keeper_change_acts()`). One that cannot is not applied alone: it waits on its card with the code `untold` (`ws_keeper_held_more()`).
- `tests/site_keeper_changed_told_test.php` goes through the whole list, so a kind added later is told or turns the test red.

## What does a line say?
- "Product 12: Stock: 5 → 3": the record by its number, the field by its label, from and to for figures, days, yes or no and choices (`ws_keeper_change_value()`). A text is told as "changed": no word of the assistant or of a visitor goes out by mail.
- 20 lines a mail, 8 a duty in the summary, the rest counted. A change taken back since has no line.
- A page is named in "Pages it changed by itself" (`site-keeper-pages-changed.md`), a publication as that (`site-keeper-publish-told.md`), each once.

## What does the mail say about taking it back?
- Once, under the last part: a change can be taken back and the duty paused in the panel, with the link to the run.
- "Undo this run" leaves what `ws_agent_undo_reverse()` has no way back for: a stock count, a deletion, a price. Its line says so (`ws_keeper_change_stays()`), and a mail of such lines alone offers the pause and no undo. Known and left: the pages' part does not mark a page's new address or folder.

## What was tried?
- Sandbox, stand-in model, told, undone and paused (confirmed 2, 2026-12-30): a product's title, a stock count and a page in one run, one mail; at once, with `tell`, after a visitor's comment was read; with the summary chosen no mail, except after the comment. "Undo this run" put the title and the page back and named the stock as left; "Pause" refused the next run.

Tests: `tests/site_keeper_changed_told_test.php`, `tests/site_keeper_tell_test.php`.
Related: docs/memory/workspace/site-keeper-pages-changed.md, docs/memory/workspace/site-keeper-publish-told.md, docs/memory/workspace/site-keeper-report.md
