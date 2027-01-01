---
name: designed-form-question-retired
description: "Take it off the page, keep the answers": a designed form's question no longer asked; where the choice is remembered, where it shows, how it comes back or is deleted for good (#19438)
module: form_answers, custom_form
---

## Can a question go from the page while its answers stay?
- Yes, since #19438 (PR #20726): the save's dialog "What happens to the answers?" offers "Take it off the page, keep the answers" beside "Save and delete the answers". Later saves of the page do not ask about that question again.
- Several questions in one save: a box for each, "Keep the answers" (the start value) or "Delete the answers for good".
- The request's words: `form_answers` (ids whose answers go), `form_answers_keep` (ids that stay). Named in both, nothing is deleted. Without the column `form_fields.rules` the refusal has `keep` false and the dialog is the old one.

## Where is the choice remembered?
- In the field's own row, `form_fields.rules` key `retired` (`pg_cf_rules_clean()`): the answers hang on that row, so the choice lives as long as they do and an update, an orphaned form's move and a published draft carry it. The page's tree would lose it with an older version, the widget is shared by pages with answers of their own.
- The mark counts only while no control of the page draws the question (`pg_form_answers_retired()`), so an older version, an undo or another page's save never leaves an asked question marked. The writer takes the mark away at the next save that finds it drawn; a control's `_cf.rules` can never set it.
- A widget on several pages: its write settles every page at once and marks the rows there (`form-widget-settles-pages.md`). On a page closed to the person the question is marked so without being asked about.
- A page's copy leaves such a question out: the copy has no answers.
- Kept without a word (API, assistant, a content editor's save): the row stays unmarked and the next full save asks. A layout put back or an assistant's change of a page calls it with no field deleted (`pg_form_page_settle()`).

## Who still sees it?
- No visitor: `pg_cf_asked_fields()` takes it out of the form, the submission, the classic layout, the mail lists and the rules. A "Show this field if" naming it is skipped, as for a field that is gone; read as an empty answer it would hide the other question for good. A new reader of a form's fields for visitors calls it too.
- Staff: filters, answer columns and the Summary tab say "(no longer asked)" when no page of the form name asks it; the submission's screen shows it only where it was answered. The CSV heading stays the plain label, since the import matches it.
- API and MCP: `asked` false on the field (`api-form-field-facts.md`). Pinegrap AI's posts leave it out.
- Flows, list views, scores and `^^name^^` keep finding the row; new submissions have no answer there.

## How does it come back, how does it go for good?
- Put back under its name (or by undo, with its row id) it takes its row and its answers. Another question given its name keeps its own row, and the one taken off is called `<name>_2` (`pg_form_answers_yield_names()`). Its line is in the automatic e-mail lists again; until 2027-01-01 the list without it counted as somebody's own text and named no later question either. With another type the row is retyped, as any changed type (`designed-form-answers-kept.md`).
- View Fields marks it "No longer asked"; its Form Field screen has "Delete the question and its answers", for whoever may change the design (`pg_designer_is_full()`). Every other field of a designed form is still refused there.
- When its last answer is gone (retention, deleted submissions) the page's next save deletes the row without a question.

Tests: `tests/form_answers_test.php`.

Related: docs/memory/designer/designed-form-answers-kept.md, docs/memory/designer/custom-form-sync.md
