---
name: bug-hunt-areas-search-audits-run
description: Bug hunt of the Search and audits screen and its Run now endpoint (search_audits.php, search_audits_run.php, includes/fn/search_audits.php), 2026-12-09: faults fixed, what read clean, what was left
module: search_audits
---

## What was the area?
- `includes/fn/search_audits.php` (engine list, status, percent, switch lists, new-site jobs, log lines and their LIKE, progress, tick, engine state, card, JSON gate), `search_audits_run.php` (Run now of the SEO score, HTML structure and accessibility passes) and `search_audits.php` (the screen and its script).

## What did it fix?
- An SEO scores Run now request worked past its time budget: once the budget was spent, each table left (products, then pages) still had `pg_seo_recalculate()` build its context and score one row before it looked at the clock. The tick now only counts the stale rows of the tables left (`pg_search_audits_seconds_left()`, `tests/search_audits_test.php`), so `done` stays right and the next request carries on.
- Run on schedule flipped while Run now drove the pass redrew the card idle between requests (badge Off or Scheduled, Run now enabled, the bar replaced by "records changed"). The switch request now posts `driving` like the card requests.

## What read clean?
- Status: a held lock is running whatever the switch, an expired lock is not, never ran is due, interval under a minute taken as a minute.
- Percent with a total of zero (null, bar at 0), switch lists (catalogue order, unknown names dropped), new-site list.
- Log lines: every literal piece in order, LIKE wildcards escaped, both languages; the text escaped on the card; accessibility lines from the last finished pass on.
- Run now with no or an unknown engine (400), a second run (409 busy, job lock), a pass not ready (409), the session closed before rendering; JSON gate: no session 401, below Manager or a disabled account 403, token checked.
- Card escaping: every text through `h()`, relative times are `<time>` elements.

## What was left, and why?
- The search index card lists its Site Log failure lines from the last eight days even after a later clean pass: the cursor file is deleted at the end of a pass, so the start of the last finished pass is not known here (`includes/fn/site_search.php`, outside the hunt's files).
- The HTML structure bar counts pages, products and groups only, not the public records (`seo_record`) the same Run now audits: the run's own note still says when it is done.
