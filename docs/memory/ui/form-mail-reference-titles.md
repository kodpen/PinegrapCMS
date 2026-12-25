---
name: form-mail-reference-titles
description: A form's e-mail and the flow box "Read a record" name the record, product or page an answer points at by its title: who may read it, what is printed when it may not be told, the flow's extra value
module: form_reference_titles
---

## What does an e-mail print for an answer that points at a record?
- A Reference, product or page answer is stored as a code or an id. `^^field^^` in a form's subject and body prints the title (`get_variable_submitted_form_data_for_content()`, `includes/fn/content.php`); before #19112 it printed `RVTX1A652B`. Several answers are joined with ", ", each stored row read on its own.
- The same function fills comment e-mail subjects, application decisions and the mail of an order's forms: one rule for all.
- The title is put in before `prepare_form_data_for_output()`, so it is escaped once in HTML. It is printed as stored, in the site's language, like every other answer. `[[...||...]]` asks only whether there is an answer.

## When is the stored code printed instead?
- The function does not know who reads the text (a visitor or staff), so it tells only what everyone may open (`pg_form_reference_label()`, `includes/fn/form_reference_titles.php`):
  - record: Complete, and among what a form that points at it offers a visitor who is not signed in (`pg_reference_shown_sql()`, `designer/reference-choices-for-visitors.md`): any public record view shows it under its filters; a draft, a deleted record or a form whose only record pages are not public keeps the code;
  - record of a form with no record page of any kind (topics, branches): its title (`collection-references.md` has the reason);
  - product: enabled and out of the recycle bin, read by id;
  - page: in a public folder that is neither archived, binned nor the drafts.
- The person signed in as the mail is sent never widens this: a manager's save must not put a private page's name into a visitor's mail.

## What does the flow box "Read a record" give?
- `form_answer_<id>` keeps the stored value: a flow may compare the code or read a product by the id. Beside it `form_answer_<id>_title` gives the title, or the stored value when there is none to tell.
- The one text `answers` reads `home: RVTX1A652B (Flat by the sea)`.
- The flow owner also gets the title of a record they may edit (`ws_change_allowed()`) and of a page they may view, public or not.
- Titles that would push the box past what a run keeps give way to the stored value, so a box that fitted before still fits.
- A flow template's "which answer goes into which column" offers the answers alone (`setupCells()` in workspace_flow.js reads the field id from the key).

Tests: `tests/form_reference_titles_test.php`, `tests/form_mail_own_fields_test.php`, `tests/workspace_flow_form_answers_test.php`.

Related: docs/memory/ui/submitted-forms-answer-columns.md, docs/memory/designer/collection-references.md, docs/memory/workspace/workspace-flows-record-get-box.md
