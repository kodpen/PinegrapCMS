---
name: bug-hunt-areas-content-review
description: Bug hunt of Content review (content_review.php, content_review_list.php, 2026-12-05): two faults fixed, what read clean, what was left and why
module: content_review, content_review_list
---

## Which area was read?
- `includes/fn/content_review.php` and `includes/fn/content_review_list.php`, with `view_content_review.php`, `content_review_action.php`, the API resource and the job's sweep and announce, on 2026-12-05 (PR "Bug hunt: content review").

## What was found and fixed?
- Set person listed every role-3 account, site members included, by name up to 1,000 rows: on a site with many members the panel users after them could not be chosen. Now only roles 0-2 and role-3 accounts with edit rights to a folder (`pg_content_review_list_people_sql()`).
- The Accessibility cell counted `seo_issue` rows; the nightly pass and a save in the visual editor each keep a row of the same check, so such a page showed one check too many. Now `COUNT(DISTINCT code)` (`pg_content_review_list_a11y_sql()`).
- Tests: `tests/content_review_hunt_test.php`.

## What read clean?
- Date states and Due soon's edges against the list condition, the next date after Mark reviewed, which items count, the person rule against `edit_submitted_form.php`, the write checks, the branches of All and Not set (no row twice), ids, the role-3 narrowing in list, action and API, the sweep's walk and its saved place, the announce claim, "Make a task".

## What was left?
- Set review date (screen and API) keeps the item's person and re-checks it: when that person lost their rights and the daily sweep has not run yet, the date is refused with "the person may not edit them". Whether to keep, release or refuse is a behaviour choice; the sweep clears it within a day.
- The Set person dialog opened from a row with no person keeps the person chosen for the row before (the view's script skips user id 0). Left: a screen change, not in these files.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/content-review.md
