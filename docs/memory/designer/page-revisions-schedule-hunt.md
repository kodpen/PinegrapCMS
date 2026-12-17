---
name: page-revisions-schedule-hunt
description: Bug hunt of page revisions and scheduled publishing (2026-12-17): search kept a page taken off the site, the repeated autumn hour moved a time; what read clean and was left
module: page_schedule
---

## What was the area?
- Revisions on save, restore (History, API), retention, two saves at once; the schedule job (`pg_page_schedule_run()` in `job.php`), time zones and clock changes, a page binned, deleted or edited after it was scheduled, translated pages, the page cache, sitemap and site search when a time fires; the designs list badge and chips, the editor's Schedule box and the API routes.
- The revisions' server side was hunted two days before (`page-versions-hunt.md`) and was read again only where the schedule meets it.

## What did it fix?
- Site search: a page taken off the site into the Drafts folder, at its time or by hand, kept the row the index wrote under its public folder until the next hourly delta run, so visitors still found its title and text. `pg_search_items_live_sql()` counts the row of a page now in Drafts only when it was indexed there (`site-search-query-and-freshness.md`).
- Editor save: the box shows a stored time to the minute and every save sends it back. Read anew, a time in the hour the clocks repeat in autumn moved an hour later (PHP reads the later 02:30), and seconds set through the API were lost. `pg_page_schedule_parse_kept()` keeps the stored time while the text still shows it (`page-schedule.md`).

## What was read clean?
- The job: due rows by direction, publish first; clearing with `AND col = <time read>` so overlapping runs move a page once; binned pages skipped; the home page kept on the site; a prototype hold; activity lines; `pg_page_cache_bump()` after a move. The sitemap cache follows the same generation number, so it is drawn again too.
- Unix times compared in SQL, so the job does not depend on the zone; the skipped spring hour is read as the moment after the jump (tested).
- Translated pages: their drawn bodies are keyed on the source body's fingerprint and share the page's folder, so a schedule moves every language at once.
- Copies start with no times: `duplicate_style.php`, `duplicate_page_f.php` (columns listed), the editor's Duplicate tab, a new version's draft (`page_versions.php` drops both keys).
- An editor left open across the job's move: a passed time is carried out by the save, so it does not undo the move.
- API: `publish_at` / `unpublish_at` need an offset, a time not sent keeps its seconds, create refuses a passed time, 409 for a page open in the editor; restore keeps the times and draft state and writes nothing for an equal tree.
- Revisions: numbered in the INSERT with retries, seed before the first change, retention and the sweep, a reused page id.

## What was left?
- A page sent to the Recycle Bin keeps its times; restored after one has passed, the job carries it out at its next tick. Whether a restore should clear passed times is the owner's call; not changed.
- The editor's "ahead" check uses the site's UTC offset of the moment the editor opened; across a clock change while it stays open, the badge can be an hour off until it is opened again.
- A page published at its time (or by hand) from Drafts is found by the site search only once the hourly delta has indexed it again.

Related: docs/memory/designer/page-schedule.md, docs/memory/designer/page-revisions.md, docs/memory/designer/page-versions-hunt.md, docs/memory/designer/site-search-query-and-freshness.md
