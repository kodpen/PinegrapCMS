---
name: custom-form-quiz
description: A custom form that is a quiz: which fields are scored, when an answer is right (Turkish letters, Other, a choice's text), when the score is written, what a draft shows
module: custom_form
---

## What is a quiz?
- A custom form with Enable Quiz on (`custom_form_pages.quiz`); its fields with "Quiz Question" on (`form_fields.quiz_question`) are the questions and "Correct Answer" (`quiz_answer`) their answers. The score in percent is `forms.quiz_score`.

## Which fields are scored?
- `pg_cf_quiz_score()` and `pg_cf_quiz_asks()` (`includes/fn/custom_form.php`, pure): every question but one "Show this field if" hid from the visitor (alone, with its group or its step), a file upload, a signature, and one whose Correct Answer is empty. Check boxes may have an empty one: the right answer is then to tick none.
- With no question left the score is 100. A shown question left blank is wrong.
- Before #17870 a hidden question counted as wrong, so nobody could reach 100%, and with an empty Correct Answer only a blank answer was right.

## When is an answer right?
- `pg_cf_quiz_same()`: the same words, letter case and spaces aside, by the default lower case or the Turkish one ("İstanbul" is "istanbul" and "Istanbul", "IRMAK" is "ırmak"; "kapı" is not "kapi"). Numbers compare by value.
- A date or time Correct Answer is read as the site reads a typed one, so the designer's box takes the site's format.
- "Other": the text typed, the option's label or both ("Other: Paris").
- A choice: its value or its text ("CA" or "California"); a Correct Answer that is some choice's value is never read as a text.
- Several lines in Correct Answer, several choices and a Ranking: `custom-form-quiz-several-answers.md`.

## When is the score written?
- When the form is sent (`custom_form.php`), and by `pg_cf_quiz_rescore()` from the stored answers when a record is completed elsewhere: at the start of `pg_send_custom_form_notifications()` (Edit Submitted Form, its item page and the list's Status, all through `pg_submitted_form_completed_actions()`), before the e-mails; when the Site API completes one; and when one is added in the panel or imported as complete: `custom-form-quiz-panel-import.md`.
- "Save for Later" writes no score and says nothing about passing; `__quiz_score` is empty for a draft. Before #17870 the draft's score stayed for good and its course lesson could not be done.
- A draft its sender completes on its record page answers with the score when it did not pass, as the form does (`pg_form_finish_message()`); a quiz not passed reaches staff's bell like any form. Both since #20416.
- An answer changed on a record that is complete already keeps its score.
- The Site API answers 0 for a score of 0, null for a draft and for a form that is no quiz.

Related: docs/memory/designer/custom-form-shown-when.md, docs/memory/designer/custom-form-other.md, docs/memory/commerce/course-blocks.md
