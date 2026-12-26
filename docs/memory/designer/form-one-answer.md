---
name: form-one-answer
description: A form that takes one answer of each member keeps that promise when two devices post at once and when a saved form is sent later; what refuses a draft (#20724)
module: form_one_answer
---

## What was wrong?
- A form set to one answer per member (`custom-form-answered-once.md`) counted the earlier answers and then stored the new one. Four devices of one member posting at the same moment stored four complete answers. PHP's session lock holds one browser only.
- A form saved for later could be sent after staff had switched the form off, and on top of an answer the member had sent meanwhile: two complete answers of one person.

## What does it do now?
- `pg_form_one_answer_hold()` (`includes/fn/form_one_answer.php`) takes a named lock for the form and the member before `custom_form.php` counts. It is left to the end of the request's connection. After 10 seconds the request goes on: the other answer is stored by then and is counted.
- Only a signed-in member and only a form that takes one answer wait. A visitor who is not signed in is never recognised, as before.
- `edit_submitted_form.php` asks `pg_form_draft_refusal()` when the sender completes a draft. The draft stays, and the sender reads why.

## What refuses a draft?
- `closed`: the form is switched off. A record that was complete once and taken back is no new answer, so it is not held; without the audit trail nobody can tell, and nothing is refused.
- `answered`: the sender has another complete answer, by the same count as the form itself (`pg_cf_answers_where()`, so an unpaid fee does not count).
- Staff with edit access to the form finish any draft.

## What is not covered?
- Changing an answer already sent, after the form was switched off: issue #20730.

Tests: `tests/form_one_answer_test.php`.

Related: docs/memory/designer/custom-form-answered-once.md, docs/memory/designer/custom-form-finished-later.md
