---
name: bug-hunt-areas-feedback-report
description: Bug hunt of the survey results report (includes/fn/feedback_report.php, 2026-12-05, #13816): the fault fixed, what was read clean, what was left
module: feedback_report
---

## What was hunted?
- `includes/fn/feedback_report.php`, `messages_survey_results.php`, the Scores card of `edit_contact.php`, the Results redirect of `messages_surveys.php`, `includes/api/resources/feedback.php` and their tests. Third hunt near the surveys; the others: `bug-hunt-areas-satisfaction-surveys.md`, `bug-hunt-areas-feedback-sends.md`.

## Which fault was fixed? (#13816)
- Grouped by Service, Staff member, Course, Event or Form, the figures above the table (NPS or mean, Answers, Answer rate, low scores) and `total` of `GET /feedback/summary` counted only the sends of that record type, while Open follow-ups counted every send. They now count every send (`pg_feedback_report_total()`, `platform/feedback-report.md`).

## What was read clean?
- The month, its stepper and bounds in the site's zone, the month CASE, the survey choice and its kind, the archived surveys in the select.
- The fold of the counted cells (an NPS 0 is an answer, an unanswered row only a send), the score text, the staff minimum on screen, in Excel and in the API, the staff grouping only to role 2 and up.
- The comments and their band filter, the frequent words (stop words, Turkish i, numbers), the Excel cells never a formula, the record links.
- The contact card's match by contact or by the hash of the e-mail or `pg_sms_number()` form, which is the form the send hashed.
- The gate of the screen and the API's enum parameters, cursor and contact rule for the user role.

## What was left?
- The staff table's Total row sums every staff member, so with one member under 5 answers the Total less the shown rows gives that member's figures. Viewers are managers only; not changed.
- The Show button keeps the month, period and grouping but not the comments' Low / Middle / High filter.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/feedback-report.md
