---
name: feedback-report-totals
description: Survey Results and the least number of answers: whose row, which Total and which headline figures are held back on the Staff member tab, the other tabs, in Excel and in GET /feedback/summary
module: feedback_report
---

## What is the rule?
- A staff member with fewer than 5 answers (`PG_FEEDBACK_STAFF_MIN`) has no score shown; nor has a row of another tab whose every answer belongs to one person the Staff member tab holds back. A total is shown only when it tells no such score, by subtraction neither.
- One rule for rows and totals (`pg_feedback_report_tells()`): a set of answers is held back when all of it is of people held back and they are one person, or have under 5 together. So a row of two such people with 5 or more shows, as the Total with the same figures does.
- An answer of no staff member is nobody's: a row with one such answer, or one of a person who is shown, shows its score.

## Which side gives way?
- The Staff member tab: with the people under 5 answers the next smallest are held back too, until at least two people with 5 answers together are. The totals and headline figures stay on every tab.
- Only when the staff members do not suffice (one person alone, or all of them under 5 together) their Total row is held back. The headline figures go with it unless an answer of no staff member stands among them.
- On the other tabs, held rows that together tell one person's score by the same rule (the Total less the rows shown) take the next smallest row with them, or their Total row where there is none.
- Counted per filter: month or year, survey, sent after; for every role. A read that failed holds everything back.

## What does the screen say?
- "Fewer than 5 answers" in the row of such a person and in a row of so few answers, all theirs; "Score held back" in any other row or Total held back, with the reason in a sentence under the table; a held figure is a dash. Surveys sent stay. Excel writes the same, and the reason in place of "Score held back" off the Staff member tab.
- API: `few` is true for the first, `held` for both.

## Who decides it?
- `pg_feedback_report_hold()` and `pg_feedback_report_hold_rows()` (pure), carried by `pg_feedback_report_read()` as `hold`, and `pg_feedback_report_row_held()` (`few`, `further` or empty). Each row's staff members come from one grouped read for the whole table. `messages_survey_results.php` (screen and Excel) and `GET /feedback/summary` ask them; a new figure, chart or export of this report asks them too.

## What does it not cover?
- Comparing two periods or filters, and the lists that show single answers by design.

Tests: `tests/feedback_report_test.php`, `tests/api_feedback_test.php`.

Related: docs/memory/platform/feedback-report.md, docs/memory/api/api-feedback.md
