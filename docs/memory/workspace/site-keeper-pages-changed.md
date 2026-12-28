---
name: site-keeper-pages-changed
description: A page the Site keeper changed by itself (site_keeper_pages_changed.php): which changes count, the one mail a run at once or in the summary, what an Undo of it does
---

## Why does the code tell it?
- Architect (2026-12-28): a page the keeper changed by itself is told by mail by code, never by the model's wish. Before, a run whose closing answer said no `tell` changed a page and nobody heard of it.
- At once unless the person chose the summary, and always at once after words from outside. One function decides, for a publication too: `ws_keeper_own_told()` (`site_keeper_publish.php`).

## Which changes count?
- `ws_keeper_pages_changed()` reads the site's rows: applied by the job itself (`applied_by_kind` `assist`), not in the trial, still standing, of the kinds `ws_keeper_page_kinds()`: details, text, taken off the site, an older version, times. A review date is no change of the page.
- A mend of the design is a row of `design_proposals` decided by the keeper; its number is below zero in the list.
- Left out: a page the same run made, and one it published or proposed to publish. Those are told as that (`site-keeper-report-made.md`).

## When does the mail go?
- `ws_keeper_look_after()` calls `ws_keeper_pages_told()` once no request of the job is open and every publication was looked at, so the pages of one run stand in one mail. A write the quiet hours held is told after it was written.
- A run that was stopped or failed never gets there: `ws_keeper_pages_sweep()` tells its pages from the general job.
- Told once: the numbers of the changes are kept in the job's config (`keeper_pages_told`), for the summary too, so a later change of the choice mails nothing old. No claim of the operations alerts is taken, as that would silence the second run of a day.
- The run's own mail (`tell`) leaves these pages out.
- A refused mail is kept on Communication > Sends.
- One nobody has seen goes on to the next address (`ws_keeper_seen_look()`): the pages travel in `$lines['pages']`, a page whose changes were taken back drops out (`ws_keeper_pages_standing()`), and with the last of them the mail.

## What does it say?
- "about-us, Page 14", with a link to the run: a page visitors may open by its address, any other by its number. A page the keeper made or whose address it wrote keeps its number too (`ws_keeper_pages_called()`): no title and no word of the assistant is mailed.
- The summary has the line "Pages it changed by itself (2): …" under the duty. Where the summary was chosen and the duty changes pages by itself, "How I tell you" on the permission's card says so (`ws_keeper_report_said()`).

## What does taking one back do?
- Coordinator (2026-12-28): the change goes back and the duty keeps a lesson; undone in two runs, that kind of change is paused in the duty (`site-keeper-upkeep.md`). One Undo of a page's change does not pause the duty, one of a published article or page does. The mail says that both can be done in the panel.

Tests: `tests/site_keeper_pages_changed_test.php`, `tests/site_keeper_report_test.php`, `tests/site_keeper_tell_test.php`.
Related: docs/memory/workspace/site-keeper-publish-told.md, docs/memory/workspace/site-keeper-tell.md, docs/memory/workspace/site-keeper-page-mending-mend.md
