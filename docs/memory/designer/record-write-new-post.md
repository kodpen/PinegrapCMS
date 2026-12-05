---
name: record-write-new-post
description: The "New post" window of the Content tab (RW2): fields asked, the address line, refusals, the record made saved for later through Add Submitted Form's writer, opened on its page
module: record_new
---

## What is it?
- Board W2 of `record-write-on-page-drawing.md`: a group's "New post" ("New record" off the blog) turns the Pages window to the part `newrecord`'s view (`style_designer_newrecord.js`), as "New collection with pages" does to `collection`. Back, "Cancel" and Escape show the tab again. Host: `_pgNewRecordHost()`.

## Which fields does it ask?
- The first Title field always (none for a collection without one), then in the form's order every required field the record page has no spot for (`pg_rec_new_asked()`, JS twin `_nrAsked()`, kept equal by a test).
- Spots: `PGRecordEditSpots.find()` on the record page's tree, its widgets prefetched, fields with their in-place control (`edit`). No tree at hand: every required field is asked.
- Controls (`pg_rec_new_control()`): text, formatted text (asked as plain lines, written as escaped paragraphs), number (stored as `pg_coll_number_value()` gives it), date, and `choice` for a pick list of one answer or radio buttons, showing option labels (`pg_rec_new_labels()`). A required field without a spot and without such a control (picture, file, reference, check boxes) is named in the line "Filled beside the page afterwards: …".
- A field starts with its default value or default option, as Add Submitted Form starts it (`pg_submitted_form_start_value()`).

## What is the address line?
- Only with pretty URLs: the record page's address and the name `record_new_address` answers 300 ms after typing (`pg_rec_new_address_name()`).
- "Change" types it only when the collection has a slug field, written to that field (`update_submitted_form_address_name()` reads it first); without one the writer makes it from the Title.

## What is refused?
- Under its field, nothing made (`pg_rec_new_refusals()` then the writer's checks): the Title empty ("Write a title first."), an asked required field empty, a value over its length, a choice outside its options, a Title or address over 255 characters, an address another record of the form holds (under the Title, or under the typed address), then Add Submitted Form's own checks (`pg_submitted_form_create_check()`: dates, e-mail, kinds).

## How is the record made?
- `designer/record_new_create` (`includes/panel/designer.php`, open to the content roles, in the page cache's dirty list): `pg_submitted_form_create()` with `complete` false, as "Save for Later" of Add Submitted Form, with only the asked fields' values and every other field's starting value. Not complete is not live: in no list, feed or sitemap.
- Then its first revision with source `designer` and the activity log line.
- Rights: `pg_rec_edit_may()` (Manager or above, or Manage Forms with the form's folder). With "Content changes wait for approval" on, a role 2 or 3 gets status `approval` and the link "Add it on its own screen" (`add_submitted_form.php?page_id=`).
- After `created` the window closes and the record opens as a tab row does (`openRecord()`).

## What did RW2 change in the Content tab?
- Its rows include records saved for later, not live (`pg_rec_content_rows()` no longer asks `complete = 1`; `pg_rec_content_live()` counts only complete ones). The count in a group's head counts them too.

## What is left for later steps?
- Publish (marking the record complete): RW4. Fields not on the page, pictures included: RW3.
- A record that is not complete is still drawn by its address on a designed record page (`record-view-filters.md`: `complete = 0` is not hidden); nothing links to it.

## Which test guards it?
- `tests/record_new_test.php`: the fields asked and the twin, controls, values, refusals, rights, the read, the record made not complete with source `designer`, the tab listing it, the wiring.

Related: docs/memory/designer/record-write-content-tab.md, docs/memory/designer/record-edit-in-place-spots.md, docs/memory/ui/submitted-form-add-delete.md
