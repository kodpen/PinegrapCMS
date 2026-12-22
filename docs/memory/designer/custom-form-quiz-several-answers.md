---
name: custom-form-quiz-several-answers
description: Quiz form's Correct Answer with several lines: the exact set for several choices, any one line for one choice or a typed answer, the order for a Ranking
module: custom_form
---

## How are several right answers written?
- "Correct Answer" (`form_fields.quiz_answer`) holds one right answer per line; empty lines and spaces around a line do not count. A stored single line needs no change.
- The box is a text area with one sentence of help under it: in Create Form Field and Edit Form Field (`includes/forms/field_form.php`) and in Page Design Studio's Form Field panel (`.sd-cf-answer` in `style_designer.src.js`).

## When is the question right?
- Read by `pg_cf_quiz_right()` (`includes/fn/custom_form.php`), which the site's form, a record completed later and the Site API all score through; a course lesson reads the score written, so there is no second comparison.
- **Several choices** (check boxes, a pick list with "multiple" on): what is ticked equals the lines exactly. One missing or one too many is wrong, and so is ticking every box. A question with one right line is failed by a wrong box ticked beside it.
- **One choice or a typed answer:** any one line is enough (several right spellings).
- **Ranking** (a text area whose kind is `ranking`): the lines are the order, first place first.
- Each line is compared by `pg_cf_quiz_same()` and may name a choice by its value or its text, line by line (`pg_cf_quiz_accepted()`).

## Why the exact set?
- Before, one right choice among the ticked ones was enough, so ticking every box answered any question, and two right choices could not be named (#17884). A score already written is not counted again.

## What limits it?
- The column is `varchar(255)`, all lines together. An answer that does not fit is never cut (a cut set or order would stand as another right answer): both boxes say so under themselves while typing, Create and Edit Form Field refuse the save (`pg_field_form_validate_quiz()`, `pg_cf_quiz_answer_error()`), and the designer keeps the answer it had.
- A design's save checks again (`pg_cf_quiz_save_values()`): the stored answer stays, a field that had none is stored with "Quiz question" off, and the save's message names the field (`pg_cf_quiz_refused()`).
- A long choice can be named by its value.
- A date field's lines are stored and shown each in its own format: `pg_cf_quiz_answer_for_input()` and `pg_cf_quiz_answer_for_output()`.

Related: docs/memory/designer/custom-form-quiz.md, docs/memory/designer/custom-form-ranking.md, docs/memory/ui/field-shared-form.md
