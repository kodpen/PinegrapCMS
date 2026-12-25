---
name: reference-choices-for-visitors
description: A form's reference field offers a visitor the records the site shows them: which record views count, which screens ask, what a stored choice does, where a record's title is printed
module: reference_choices
---

## What is the rule?
- A form's reference field offers a visitor the records the site shows them, and the send takes the same ones.
- It holds where the form pointed into has a public record view: a record view component open to everyone on a public page (`pg_sw_form_widget_public()`), or a classic form item view in a public folder without submitter security. A form without one (branches, towns) offers every complete record.
- A record counts when any view the visitor may open shows it, by that view's own filters (`pg_sw_record_filter_clause()`, strict). A view behind a sign-in counts for who may open it; a view for the submitter gives the visitor their own records. Pages in the bin, among the drafts or in an archived folder do not count.
- The 500 newest are the 500 newest the visitor is shown. The views are one condition in the query (`pg_reference_shown_sql()`), not a question a record.

## Which side is each caller on?
- Visitor: the designed form and its rows editor, `custom_form.php`, an edit from a form item view page (`edit_submitted_form.php` for somebody who does not manage the form), record edit in place.
- Everything, as `pg_coll_reference_options()` gives it: Add / Edit Submitted Form, the imports, the external API and MCP, the Workspace.

## What about a choice stored earlier?
- It stays stored, also when its sender saves the record again: the stored codes are added to the choices (`pg_reference_with_stored()`), named by the code where the reader is not shown the record.

## Where is a title held back?
- `pg_reference_told_names()`: a page names a record its form's record views show the reader; somebody who may edit the form's records reads every title. Asked by the `__ref` binding, a feed's category, the structured data's section and the label of an address filter (`?category=`).
- What goes to other people (search index, SEO pass, an e-mail) is judged for a visitor who is not signed in (`pg_reference_for_everyone()`).

## When are the filters asked?
- At the page and again at the send, so a planned or an ended record follows the clock. A page with a form carries its token and is never kept by the page cache; a kept list follows `platform/record-live-time.md`.

Tests: `tests/reference_choices_test.php`.

Related: docs/memory/designer/collection-inputs.md, docs/memory/designer/collection-references.md, docs/memory/ui/form-mail-reference-titles.md
