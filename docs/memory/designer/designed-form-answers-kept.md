---
name: designed-form-answers-kept
description: A page's copy has a form widget of its own, and a save that would delete a form field with answers asks first or is refused, naming the page and the number (#19170)
module: form_answers, page_copy_parts, custom_form
---

## Does a copied page share its form with the first page?
- No, since #19170 (architect: both halves). `pg_page_copy_own_form_widgets()` gives the copy a widget of its own before `pg_page_copy_designed_form()` writes its fields. It is the server's twin of the designer's "Make a copy for this page" (`_swForkForThisPage()`, browser only): same layout and settings, named `<page>-form-widget`, without field row ids and without the shared form name.
- Symptom: a question deleted on the copy left last year's page at once, and that page's next save deleted 501 answers.
- Any other widget, and a form widget that shows another page's form, stays shared.
- Pages copied before stay shared and are not rewritten; the question below protects them.

## What does each way of copying do?
- Duplicate Page, File Manager paste, Duplicate and Duplicate Folder (all `duplicate_page()`): a form of its own for each page.
- Duplicate Design: the new design's pages have forms of their own; two of its pages that shared one form share the new one (`$made`).
- New version of a live page, a release bundle's copy, an experiment's variant: `duplicate_page()` with `write_back`; the draft keeps the live page's widget, because it is written back onto that page.
- The API's `copy_from` and the assistant's new page refuse a page that has a form.

## What happens when a save would delete a field that has answers?
- `includes/fn/form_answers.php` works out the loss before anything is written; the refusal has `code` `form_answers`, the sentence (page, question, number of answers), the field ids and page ids. The editor asks and sends the ids back as `form_answers` (delete) or `form_answers_keep` (`designed-form-question-retired.md`); a word for one field is none for another.
- Asked at two writes: the widget (`shared_component` `update`, every page it stands on whose content the person may edit now, only what this change takes away; `form-widget-settles-pages.md`) and the page save (`pg_designer_screen_post()`, all the page would lose). One save asks about a field once.
- An answer is a submission whose value or file is not empty. A field without answers goes as before.
- The writer is the last guard: without the word `pg_cf_sync_page_form()` keeps the row and its answers, sets it not required, clears its visitor rules but not its kind, its "Other" texts and the values its options had, and returns its id in `kept`. So a caller that never asks (API, MCP, assistant, a content editor's save) deletes nothing.
- A no stops the save; nothing is lost and the edit stays unsaved in the editor.

## Which changes are no deletion?
- A new name or type (the row id decides, `custom-form-sync.md`); undo before the save; adopting an orphaned form.
- Undo after a save that deleted the answers brings the question back as a new field, without them.

Tests: `tests/form_answers_test.php` (a new caller of the writer fails it: decide there what it does about answers).

Related: docs/memory/designer/designed-form-question-retired.md, docs/memory/designer/custom-form-sync.md, docs/memory/designer/custom-form-page-copy.md, docs/memory/designer/widget-copy-for-this-page.md
