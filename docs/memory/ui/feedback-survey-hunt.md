---
name: feedback-survey-hunt
description: Bug hunt of the survey editor and its list (edit_feedback_survey.php, messages_surveys.php, feedback_surveys.php, 2026-12-18): a form survey's choice field tied to its form, what read clean
module: feedback_surveys
---

## What was fixed?
- A form survey with "Sent: When <field> is chosen as" and "Form: Any form" queued a row for every submission of every form; each waited 90 days (`PG_FEEDBACK_FORM_WAIT_DAYS`) and was cancelled, and the survey could then only be archived. A field of another form (posted without the screen's script) never sent at all.
- Now `pg_feedback_survey_input()` takes `known['fields']` (field id => form id) from `edit_feedback_survey.php`: "Any form" stores the field's form, another form is refused, a field not offered reads as none. Test: `test_feedback_surveys_input_ties_the_field_to_its_form`.

## What read clean?
- The edit screen: token on every POST, manager gate, archived survey answers 404, the list's Test and Delete or Archive buttons, the hidden first Save against Enter, kind lock once used, posted values kept after a refused save, every staff text escaped, every user-facing text through `lang()`.
- `pg_feedback_survey_input()` on odd input (strings for arrays, negative delay, empty extras), `pg_feedback_choices_split()`, `pg_feedback_delay_split()`, the texts JSON round trip, the WhatsApp card's escaping.
- Removing or renaming an extra question breaks no earlier answer: answers are stored as first-language label and answer pairs, not by position (`pg_feedback_answer_input()`).
- `assets/js/feedback_survey.js`: a removed extra question is cleared and posts nothing; language tabs, preview, field list narrowed to the chosen form.
- The Results screen's scope, band and grouping input, the fold's sums and rounding (`pg_feedback_percent()`, `pg_feedback_average()`), the Excel sheet (text cells, never formulas), the audience rules Last survey score and Answered a survey.

## What was left?
- Filter ids of service, event, course, mailbox and place are not checked against the offered lists; a stale id keeps the survey from sending. Not changed: the select shows only offered ids.

Related: docs/memory/ui/messages-area-survey-edit.md, docs/memory/platform/feedback-loop-hunt.md
