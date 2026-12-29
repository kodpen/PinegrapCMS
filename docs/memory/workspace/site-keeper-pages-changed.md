---
name: site-keeper-pages-changed
description: A page the Site keeper changed by itself (site_keeper_pages_changed.php): which changes count, how a page is named in the mail and the summary, what an Undo of it does
---

## Which changes count?
- `ws_keeper_pages_changed()` reads the site's rows: applied by the job itself (`applied_by_kind` `assist`), not in the trial, still standing, of the kinds `ws_keeper_page_kinds()`: details, text, taken off the site, an older version, times. A review date is no change of the page.
- A mend of the design is a row of `design_proposals` decided by the keeper; its number is below zero in the list.
- Left out: a page the same run made, and one it published or proposed to publish. Those are told as that (`site-keeper-report-made.md`).

## When does the mail go?
- With everything else the run changed by itself, in one mail: `site-keeper-changed-told.md`.
- A refused mail is kept on Communication > Sends.
- One nobody has seen goes on to the next address (`ws_keeper_seen_look()`): the pages travel in `$lines['pages']`, a page whose changes were taken back drops out (`ws_keeper_pages_standing()`), and with the last line the mail.

## What does it say?
- "about-us, Page 14", with a link to the run: a page visitors may open by its address, any other by its number. A page the keeper made or whose address it wrote keeps its number too (`ws_keeper_pages_called()`): no title and no word of the assistant is mailed.
- The summary has the line "Pages it changed by itself (2): …" under the duty. Where the summary was chosen and the duty changes anything by itself, "How I tell you" on the permission's card says so (`ws_keeper_report_said()`).

## What does taking one back do?
- Coordinator (2026-12-28): the change goes back and the duty keeps a lesson; undone in two runs, that kind of change is paused in the duty (`site-keeper-upkeep.md`). One Undo of a page's change does not pause the duty, one of a published article or page does. The mail says that both can be done in the panel.

Tests: `tests/site_keeper_pages_changed_test.php`, `tests/site_keeper_report_test.php`, `tests/site_keeper_tell_test.php`.
Related: docs/memory/workspace/site-keeper-changed-told.md, docs/memory/workspace/site-keeper-publish-told.md, docs/memory/workspace/site-keeper-page-mending-mend.md
