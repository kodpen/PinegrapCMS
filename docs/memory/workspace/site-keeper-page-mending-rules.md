---
name: site-keeper-page-mending-rules
description: The duty "Mend the pages" (SK18b): which element stands out in a week, which pages are never touched, the causes it may name, the look back on day 5; the site judges, not the assistant
---

## Who judges?
- The site, in `includes/workspace/page_mending.php`: which element stands out, which page is never touched, which causes there are, whether a mend helped. The assistant looks at the page and names a cause from the list with what it saw.
- The counts (`visitors/page-trouble-counts.md`) come from browsers and can be forged, so each rule below has its floor.

## When does an element stand out?
- `ws_mend_read()`: the last whole week, ending yesterday, against the page's own four weeks before it, for each device class.
- The page has 100 views that week, the element was counted 5 times on at least 3 different days, and its share is 3 times the middle of the earlier weeks. Two earlier weeks over the floor are the least history.
- Architect (2026-12-28): the floor is page views, for each device class; the counts keep nothing of a visitor. It keeps thin weeks out and is no proof against forged counts: what holds those is the cause that has to be seen before anything is changed, one page a run and the restore point.
- Architect (2026-12-28): a fault as old as its page has the same share every week and never stands out. In a week in which nothing does, an element whose share was 10 % or more in every week is taken, the highest first, and the report names it "always so" (`why`: `always`).
- One that ended as "Not verified" is kept with its share and not opened again while the share is no more than a third higher (`ws_mend_not_seen_yet()`).
- The figures are settings (`page_mending`, `ws_mend_settings()`): floor, least, times, always, pages a run (1, at most 3), `not` (pages a person named).

## Which pages are never touched?
- `ws_mend_never()`: a cart, checkout or receipt page, by its type or a widget it draws; a legal page, by a setting that points at it or by its name (`pg_site_legal_items()`, also where a name only may be one); the home page; a page a person named; one off the site.

## Which causes are there?
- `ws_mend_causes()`: looks like a link, covered by a layer, too small, a broken link, a field that refuses without a word. Each explains certain counts only. Another cause, or one with nothing seen for it, is "Not verified": a line in the report and no change.

## What does day 5 say?
- `ws_mend_looked_back()`: helped when the share fell by at least a third, else not; too few views say nothing. Two mends without result and none that helped between them leave the page to a person (`ws_mend_may_try()`).

## What is the assistant told?
- `read_stuck_pages`, a reading tool of the area `page_design`, given to a job of this duty alone (`ws_mend_job_duty()`): the page of the run, its elements with page views and shares, the causes. It takes nothing.
- A label and an address come from a visitor's browser. Only what stands in the page's own saved design is told (`ws_mend_own()`): the page's tree, its components, its form's labels. The rest is left out and counted (`left_out`). So nobody outside writes a word the assistant reads, and the run is not marked as one that knows words from outside, which would hold every mend back (`job-outside-words-mark.md`).
- A page without a design is left out for the same reason; the page tools could not mend it.
- An element's name is `ws_mend_key()` of the counted element, for the notebook and the look back.

Tests: `tests/page_mending_test.php`.
