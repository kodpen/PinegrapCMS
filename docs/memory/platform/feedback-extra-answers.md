---
name: feedback-extra-answers
description: Where the answers to a survey's Extra questions are read (Survey Results' Comments, its Excel file, the contact card's Scores, the task drawer's Survey answer) and the one function that reads them
module: feedback
---

## How are they stored, and what reads them?
- `feedback_responses.answers`: a JSON list of `question` and `answer`, the question in the first language's words when it was asked, NULL with none (`pg_feedback_answer_write()`).
- `pg_feedback_answers_read()` gives them as text to every place that prints: a question renamed or removed since keeps its stored words, several choices are joined by commas, an unreadable value gives nothing. It does not escape.
- `pg_feedback_answers_html()` draws them, escaped, as `pg-gather` lines under the answer; an answer too long for the rest of the line goes to a line of its own. A new place uses these two.
- Symptom fixed (#21183): the answers were stored and given by the API, and no screen, sheet or task showed them.

## Where are they shown?
- Surveys › Results, "Comments": under the comment; an answer with no comment is listed too. The comment stands whole (it was cut after two lines, with no way to the rest).
- Excel, sheet Comments: a column a question (`pg_feedback_report_notes()`), so an answer sorts and filters; past `PG_FEEDBACK_SHEET_QUESTIONS` columns the rest share "Other extra answers". Sheet Results holds figures, so it gets "Extra questions answered", how many answers of the row hold one; a row held back has none there (`feedback-report-totals.md`).
- The contact card's "Scores", under each score. The card shows no comment.
- The task drawer's "Survey answer" (`answers` of `pg_feedback_followup_part_present()`), under the comment. The task's description still quotes the comment alone: it is written once, often before the extra questions are answered.

## Who sees them?
- Whoever sees the comment: they come with the same row, behind the same gate (`feedback-report.md`). A role 3 user without the contacts right is refused the screen, its Excel file and the contact (confirmed 1, 2026-12-26).
- The erasure empties `answers` with `comment`, and the export gives both (`feedback-store.md`). A survey has no retention period of its own.

## What does it cost?
- No query was added: `answers` is read with the comment. The newest 2,000 answers with a comment or an extra answer are read, so Frequent words comes from the comments among them.
- 70,000 answers in one month, sandbox: Results 364 ms (326 before), its Excel file 380 ms (311 before) (confirmed 1, 2026-12-26).

Tests: `tests/feedback_test.php`, `tests/feedback_report_test.php`, `tests/feedback_followup_test.php`.

Related: docs/memory/platform/feedback-report.md, docs/memory/platform/feedback-followup.md, docs/memory/platform/feedback-answer.md, docs/memory/platform/feedback-store.md
