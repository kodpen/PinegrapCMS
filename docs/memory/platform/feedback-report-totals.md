---
name: feedback-report-totals
description: Survey Results and the least number of answers: whose row, which Total and which headline figures are held back on the Staff member tab, the other tabs, in Excel and in GET /feedback/summary
module: feedback_report
---

## What is the rule?
- A staff member with fewer than 5 answers (`PG_FEEDBACK_STAFF_MIN`) has no score shown, and a total is shown only when it tells no such person's score, by subtraction neither.

## Which side gives way?
- The Staff member tab: with the people under 5 answers the next smallest are held back too, until at least two people with 5 answers together are. The totals and headline figures stay on every tab.
- Only when the staff members do not suffice (one person alone, or all of them under 5 together) their Total row is held back. The headline figures go with it unless answers of no staff member stand among them and make at least 5 together.
- The other tabs then hold back a row made of those people's answers alone, or of fewer than 5, and the next smallest rows until other answers are among the hidden ones; their Total row where none are. At any other time a service shows from one answer on.
- Counted per filter: month or year, survey, sent after; for every role. A read that failed holds everything back.

## What does the screen say?
- "Fewer than 5 answers" in the row of such a person, "Score held back" in any other row or Total held back, the reason in a sentence under the table; a held figure is a dash. Surveys sent stay. Excel writes the reason in the cell of a Total or a row that is not a person's.

## Who decides it?
- `pg_feedback_report_hold()` and `pg_feedback_report_hold_rows()` (pure), carried by `pg_feedback_report_read()` as `hold`, and `pg_feedback_report_row_held()`. `messages_survey_results.php` (screen and Excel) and `GET /feedback/summary` ask them; a new figure, chart or export of this report asks them too.

## What does it not cover?
- Comparing two periods or filters, and the lists that show single answers by design.

Tests: `tests/feedback_report_test.php`, `tests/api_feedback_test.php`.

Related: docs/memory/platform/feedback-report.md, docs/memory/api/api-feedback.md
