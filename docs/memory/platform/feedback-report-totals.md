---
name: feedback-report-totals
description: Survey Results and the least number of answers: whose row, which Total and which headline figures are held back on the Staff member tab, the other tabs, in Excel and in GET /feedback/summary
module: feedback_report
---

## What is the rule?
- A staff member with fewer than 5 answers (`PG_FEEDBACK_STAFF_MIN`) has no score shown, and a total is shown only when it tells no such person's score, by subtraction neither.

## Which side gives way?
- The Staff member tab: with the people under 5 answers the next smallest are held back too, until at least two people with 5 answers together are. The totals and headline figures stay on every tab.
- Only when the staff members do not suffice (one person alone, or all of them under 5 together) their Total row is held back. The headline figures and every row of the other tabs go with it when no answers of no staff member stand in the report, or too few to make 5.
- Counted per filter: month or year, survey, sent after; for every role. A read that failed holds everything back.

## What does the screen say?
- "Fewer than 5 answers" in the row of such a person, "Held back" in a further person's, one sentence under the table; a held total says it would tell the score of a staff member with fewer than 5 answers. Surveys sent stay. Excel writes the same words.

## Who decides it?
- `pg_feedback_report_hold()` (pure), carried by `pg_feedback_report_read()` as `hold`, and `pg_feedback_report_row_held()`. `messages_survey_results.php` (screen and Excel) and `GET /feedback/summary` ask them; a new figure, chart or export of this report asks them too.

## What does it not cover?
- Comparing two periods or filters, and the lists that show single answers by design.

Tests: `tests/feedback_report_test.php`, `tests/api_feedback_test.php`.

Related: docs/memory/platform/feedback-report.md, docs/memory/api/api-feedback.md
