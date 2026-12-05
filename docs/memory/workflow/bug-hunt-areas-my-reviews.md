---
name: bug-hunt-areas-my-reviews
description: Bug hunt of the application programmes' "My reviews" code (application_my_reviews.php, 2026-12-05): three faults fixed, what read clean
module: application_my_reviews
---

## Which area was read?
- `includes/fn/application_my_reviews.php` with `my_reviews.php`, `assets/js/my_reviews.js` and `tests/application_my_reviews_test.php`, on 2026-12-05 (PR #13690).

## What was found and fixed?
- A post on a review that can no longer be changed (round over, round no longer current) answered the autosave with "This review was sent"; Send, Previous or Next came back with no message at all. Now `pg_application_review_closed_message()` names the reason for both.
- Previous, Next or Enter on a To do review with nothing typed saved it and turned its pill to Started. Now an untouched To do review is not written (`pg_application_review_scores_blank()`).
- An autosave after the review was sent in another tab answered "Saved" while nothing was written (the UPDATE matched no row). Now the save fails when the review is no longer open.

## What read clean?
- Ownership of every read (user id or juror row, not revoked, no conflict, no draft programme), blind review hiding, the weighted total and Send's audit, refresh and announcement, the reminder stages and their claim, the queue's Previous and Next, the escaping of answers.

## What was left?
- "I know this applicant" writes every insert the plan has for the entry; an unstarted review whose reviewer left the entry's pool (only after a change of the category field) would then not be dropped, so the entry could get one reviewer too many. Too rare to change here.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/application-review-my-reviews.md
