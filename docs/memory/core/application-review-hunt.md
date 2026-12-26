---
name: application-review-hunt
description: Screen bug hunt of the application review desk (2026-12-11): the programme's tabs, the outside juror's page, report, Excel, API and events; five screen faults fixed, what read clean, what was left
module: application_report
---

## Which area was read?
- The programme screen's Set-up, Reviewers, Entries, Decisions and Report tabs (`edit_application_program.php`), the outside juror's page (`application_juror.php`) and the shared scoring screen, the Excel export, `includes/api/resources/application_programs.php` and the two events, on 2026-12-11.
- Opened on a sandbox at 1440 and 390 px, light and dark, with a seeded programme (13 entries, every eligibility and decision, sent, started, to do and conflict reviews, a 60-letter juror name, an 85-letter criterion) and an empty one.

## What was found and fixed?
- Entries, Decisions and Report: an empty band about 48 px high above every table. `.table` has a 3rem top margin, which only `.card .table` takes back; these tables sit in a `.pg-card`. Now they have `mt-0`.
- Reviewers tab at 390 px: a long outside juror's name ran out of the card and the page scrolled sideways. The name is a `<strong>`, and the row title's ellipsis has no effect on an inline element. Now it has `d-block`.
- Scoring screen ("My reviews" and the juror's page): a long criterion name was cut with "…", so the reviewer could not read what they were scoring. Its heading now has `pg-list-row-head-wrap`, so the name wraps.
- Set-up at 390 px: the number field kept its own width (about 8rem), so the criterion's name field shrank to a few letters. The weight is now `.pg-ap-weight`, 5.5rem.
- Report on a phone: an empty card ("No reviewers yet.", "No applications yet.") centred its words in a cell spanning a table wider than the screen, so the words were off screen. Now a card with no rows shows the words under its title, with no table.
- Checked by `tests/application_review_screen_test.php`, which reads the source because the screens need a database.

## What read clean?
- The juror link's states (invalid 404, withdrawn 403, expired 410, an autosave refused after expiry with "This link can no longer be used."), its autosave and Send with the confirm.
- The Excel workbook: three sheets, cells placed by column index, so a gap does not shift the columns after it.
- The API's code words against the stored codes (eligible, consensus, decision), the folder rule for the user role (role 3), the cursor, and the event payload.

## What was left?
- At 390 px the scoring screen's 1-to-10 choice wraps, with "10" alone on a second line. It still works.
- The status pill after the programme's name in the page heading shows as plain text where the heading's tags are stripped (mobile title). This is the shared header's behaviour, not this area's.

## What did the code hunt of 2026-12-18 find?
- PR #16214, the area's code (set-up, entries, jurors, correction link, scoring, ranking, decisions, report). A new criterion took a removed criterion's id (`application-review-criterion-ids.md`); a decimal comma answer failed a range rule (`application-review-rules.md`).
- Read clean: review ownership on every read, the juror link states, the shortlist and tie rule, the waitlist call's lock, the decision e-mail claim, the result shown only once mailed and only to the submitter, the reminders' claim.

Related: docs/memory/core/application-review-overview.md, docs/memory/core/application-review-report.md, docs/memory/core/application-review-jurors.md, docs/memory/core/my-reviews-hunt.md
