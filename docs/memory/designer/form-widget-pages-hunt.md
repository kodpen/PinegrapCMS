---
name: form-widget-pages-hunt
description: Bug hunt of one form in a component on forty pages (2026-12-31, #23895): a name given twice, pages that got a form without its fields, a changed kind, swapped names in mails, signatures
module: form_widget_settle, form_answers, form_view_signature
---

## What did the hunt of the pages a form widget stands on fix?
- A question renamed to the name of one taken off with its answers kept: the form had two rows of one name, the controls took the wrong ones, answers changed places and every visitor was refused for a field nobody saw (`designed-form-question-retired.md`).
- A page that shows a form from then on without a save in the Studio kept no fields for it ("page not found" for the visitor), or its old ones (refused for a field that is gone). Writers that now call `pg_form_page_settle()`: a restored revision and an assistant's or API change of a layout (`pg_page_rewrite()`, `pg_design_ai_write_page()`), a page the API makes in the design's frame, the list and detail page of a collection, an imported page, the missing feature pages.
- A record whose question changed its kind lost its file, and all but one of several choices, at the next staff save (`ui/form-changed-after-answers.md`).
- The mails made from the fields printed another question's answer after two names were swapped.
- A group of choices renamed and given a new first choice in one save counted as a question taken off.
- A designed page sent as an e-mail showed a signature as a picture that never loads (`signature-in-record-widget.md`).

## What read clean?
- Tried on a sandbox with forty pages, by HTTP: a field added, renamed, made required, removed with its answers kept, turned from a text into a choice; the component inside another one; the form taken out and put back; a page's copy; a draft written back onto its page after the form changed.
- A visitor with the page open from before: fields are posted by row id, so a rename lands right; a new required field is asked for and the rest stays typed.
- `pg_form_answer_replace()` and its callers: the new rows are written before the old ones go.
- The time of a save: `form-widget-settles-pages.md`.

## What was left?
- Two form widgets on one page: the second is refused for the first one's required question (#23909, needs a decision).
- A widget on a page draws a signature's picture for a visitor its file is closed to; only the written layout says it in words. Read, not tried.
- The Studio itself was not opened: its saves were sent as it sends them.

Tests: `tests/form_widget_settle_test.php`, `tests/form_changed_after_answers_test.php`, `tests/signature_in_record_widget_test.php`.

Related: docs/memory/designer/form-widget-settles-pages.md, docs/memory/designer/form-widget-pages-completed.md
