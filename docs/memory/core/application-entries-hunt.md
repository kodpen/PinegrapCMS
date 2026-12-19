---
name: application-entries-hunt
description: Code bug hunt of the application review desk's Entries, Decisions and Report tabs, Excel, API and events (2026-12-19): two faults fixed, what read clean, what was left open
module: application_ranking
---

## Which area was read?
- `includes/fn/application_ranking.php`, `application_decisions.php`, `application_report.php`, their handlers in `edit_application_program.php`, `includes/api/resources/application_programs.php` and the result on `get_form_item_view.php`, on 2026-12-19. Tests: `tests/application_entries_hunt_test.php`.

## What was fixed?
- Shortlist cut: judged on four decimals while the Entries tab, Decisions tab and API show two. Totals 7.33, 7.66, 7.50 give 7.4967, shown 7.50, and a cut-off of 7.5 left it out; two entries both shown 6.50 were split by a top 1. Now `pg_application_ranking()` cuts on the shown score and keeps the finer order inside the cut (`application-review-ranking.md`).
- Decisions saved together: with "accept the next on the waitlist by itself" on, a row set to Declined above a row set to Waitlisted in one "Save the chosen decisions" called the waitlist before the new waitlisted entry was recorded. `pg_application_decision_changes()` now returns declined last (`application-review-decisions.md`).

## What read clean?
- Combining: one reviewer, a reviewer below five scores, a removed criterion (the stored total counts), the consensus bound strictly above, Settle twice (the second changes nothing), categories with no entries, not eligible and unscored entries left unranked, scores stored with `round()`.
- "Start round N" twice or by two people: the `round = ?` guard on the programme moves the shortlist once.
- Decisions: the claim before each e-mail (double click, two people), the preview rendered by the same function as the send, no address counted and never sent, the waitlist lock and the empty waitlist, declined only from accepted, the result only once mailed and only to the submitter, an `audit_log` line for each change, call, cut, settle, mail and round.
- Report and Excel: strings written as inline strings, so `=`, `+`, `-`, `@` never become a formula; removed reviewers left out as recorded.
- API: paging by cursor, enum filters, `forms:read`, 404 outside the owner's folders, no reviewer or note; GET only, so no event on a dry run. `application.scored` and `application.decided` fire once per change.

## What was left open?
- "Start round N" moves every entry flagged shortlisted, with its decision kept: an entry rejected or declined while shortlisted (a decided entry keeps its flag when the cut is applied again) moves into the next round and is given out again. Which decided entries move on is a product question for the architect.
- An accepted entry declined before its acceptance e-mail went keeps `mailed_at` 0 and leaves the e-mail queue, so the submitter never sees "Place declined".
- Settle or "Let it in" pressed twice shows "Write a note …" beside the notice of the first press, though the note was written.
- The Entries tab draws every entry of the round with no paging; a row looks itself up with `in_array()` in the ranked list, slow only with thousands of entries in one category.

Related: docs/memory/core/application-review-ranking.md, docs/memory/core/application-review-decisions.md, docs/memory/core/application-review-report.md, docs/memory/core/application-review-hunt.md
