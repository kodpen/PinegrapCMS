---
name: reference-choices-for-visitors
description: A form's reference field offers a visitor the records the site shows them: which record views count, the sign-in line, System Status "Form Choices", a stored choice, printed titles
module: reference_choices, reference_choice_status
---

## What is the rule?
- A form's reference field offers a visitor the records the site shows them, and the send takes the same ones.
- It holds where the form pointed into has a record view of any kind, wherever it stands: open to everyone, behind a sign-in, in Drafts, in the Recycle Bin, archived or on no page yet (`pg_form_reference_has_record_page()`). Only a form without any (branches, towns) offers every complete record.
- A record counts when any view the visitor may open shows it, by that view's own filters (`pg_sw_record_filter_clause()`, strict). A view behind a sign-in counts for who may open it; a view for the submitter gives the visitor their own records. A view in the bin, among the drafts or in an archived folder shows nobody anything.
- The list is the 500 newest the visitor is shown. A value sent, or one an address gives (`?value_<id>`, the field's own parameter), is asked for by itself under the same condition (`pg_reference_offered()`), so an older record the site shows passes and is drawn. The views are one condition in the query (`pg_reference_shown_sql()`), not a question a record.

## What when nothing is left to choose?
- A required field stays required: the visitor cannot send the form (#20365). A record without its reference is worse than a form that asks for a sign-in.
- The link "Sign in to see the choices of this field." stands beside the field, or under the rows of a rows field, for somebody not signed in and only where a view waits behind a sign-in (`pg_reference_sign_in_hint()`). It comes back to the form.
- System Status has the amber line "Form Choices", not scored: each form a visitor may open whose required reference field, its own or one in its rows, offers nobody signed out anything, with a link (`includes/fn/reference_choice_status.php`). It is kept ten minutes with the other checks. The designer says the rule under Form Field → Kind.
- The line reads all forms' views from `pg_sw_widget_page_index()` once: 58 such forms on 368 pages took 62 ms, against 3.5 s with a search of the page trees for each view.

## Which side is each caller on?
- Visitor: the designed form and its rows editor, `custom_form.php`, an edit from a form item view page (drawn by `get_form_item_view.php`, saved by `edit_submitted_form.php` for somebody who does not manage the form), record edit in place.
- Everything, as `pg_coll_reference_options()` gives it: Add / Edit Submitted Form, the imports, the external API and MCP, the Workspace.

## What about a choice stored earlier?
- It stays stored, also when its sender saves the record again: the stored codes are added to the choices (`pg_reference_with_stored()`), named by the code where the reader is not shown the record.

## Where is a title held back?
- `pg_reference_told_names()`: a page names a record its form's record views show the reader; somebody who may edit the form's records reads every title. Asked by the `__ref` binding, a feed's category, the structured data's section and the label of an address filter (`?category=`).
- What goes to other people (search index, SEO pass, an e-mail) is judged for a visitor who is not signed in (`pg_reference_for_everyone()`).

## When are the filters asked?
- At the page and again at the send, so a planned or an ended record follows the clock. A page with a form carries its token and is never kept by the page cache; a kept list follows `platform/record-live-time.md`.

Tests: `tests/reference_choices_test.php`, `tests/reference_choice_status_test.php`.

Related: docs/memory/designer/collection-inputs.md, docs/memory/designer/collection-references.md, docs/memory/ui/form-mail-reference-titles.md
