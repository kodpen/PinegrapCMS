---
name: bug-hunt-areas-record-write-on-page
description: Bug hunt of writing a record on its page (the Content tab, New post, Fields not on this page, 2026-12-05): what was fixed, what read clean, what was left
module: record_edit, record_content, record_new
---

## Which area and files?
- Writing a record on its page, RW1 to RW3 (`designer/record-edit-in-place-overview.md`): `includes/fn/record_content.php`, `record_new.php`, `record_edit.php`, the designer sub actions `content_records` and `record_new_*`, the host `openRecord()` in `style_designer.src.js`, the parts `newrecord` and `recordedit`. PR `[iş] Bug hunt: writing a record on its page`.

## What was fixed?
- A row of the Content tab, or a record made by "New post", whose record the record page's view filters leave out: the Preview drew the page's default record and "Edit content here" turned on for that other record. `openRecord()` now names the record (`_sdRecEdit.want.record`) and the part's `read()` turns the switch on only for it.
- "New post" stored a number as typed (`12,5`, ` 7 `): the writer's check normalises it in a live form the write does not reuse, so it sorted and filtered wrong. `pg_rec_new_values()` gives `pg_coll_number_value()`.
- "Create and write" did nothing for a collection without a Title field (or with no fields): the window refused a Title it never drew. It asks for a Title only when there is one.
- A choice in "New post" listed its option values, not their labels; the read now carries `labels` (`pg_rec_new_labels()`).

## What read clean?
- CSRF: `designer` actions carry `token`; `record_edit_*` call `validate_token()`. Rights: `pg_rec_edit_may()` everywhere (Manager or above, or Manage Forms with the form folder's edit right); approval answers `approval`.
- Dates arrive as `YYYY-MM-DD`, which `validate_date()` and `prepare_form_data_for_input()` take. A formatted text typed in the window is escaped into paragraphs. Every value is escaped in the window, the tab and the side panel.
- A record saved for later is listed as not live; a duplicate address gets a suffix from `get_unique_submitted_form_address_name()`.

## What was left?
- A record left out by the view filters still cannot be written from its page; whether the Preview should draw it anyway is a Preview-as rule, not changed here.
- Opening from the tab the record the Preview already draws does not read it again, so the switch stays as it was.

Related: docs/memory/workflow/bug-hunt-areas-record-edit-in-place.md, docs/memory/designer/record-write-new-post.md
