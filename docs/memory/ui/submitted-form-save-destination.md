---
name: submitted-form-save-destination
description: Where Edit Submitted Form goes after a save: the record's changed address name, the edit form's parameter taken out; and when staff are not asked for a required rows field
module: submitted_form_destination
---

## Which send_to is changed after a save?
- Only the record's own address: `[site folder/][language/]<page>/<old name>` where the page answers for the form's records by name. The last part becomes the new name; the query string, the fragment and a closing slash stay.
- `pg_submitted_form_renamed_send_to()` (pure) reads the address, `pg_submitted_form_page_names_records()` asks the page: a classic form list view page of the form, a designed page whose first record view shows the form (`pg_sw_record_named_on_page()`), or a designed list whose detail page shows it. Both are in `includes/fn/submitted_form_destination.php`.
- Every other address is left as it is: another page, a product, a deeper path or another site that happens to end in the old name. `pg_safe_redirect_path()` still refuses another site afterwards.
- A record getting its first name had no address of its own by name, so nothing is changed. A record left without a name keeps the old address, which leads on ([[submitted-form-overview]]).

## How is the edit form's parameter taken out?
- `pg_submitted_form_send_to_without_edit()` (pure) removes `edit_submitted_form=true` wherever it stands in the query string: the question mark stays while another parameter follows and goes when none does; the fragment and look-alikes (`edit_submitted_form=trueish`) stay.
- Before, `/view?edit_submitted_form=true&r=A` became `/view&r=A`, a 404. (#20869)

## What did it fix?
- The new name replaced the last part of any `send_to` (#20646): a first save opened with `send_to=/home-1` went to `/<new name>`, a 404; so did a save opened from the panel's own list. The fragment was dropped too, and an address with `r=` anywhere in it (`?order=1`) was never renamed.

## When are staff not asked for a required rows field?
- As for every other field on Edit Submitted Form: the record is complete, it holds no answer row for the field (added after the submission was sent) and the list is still empty; or the form's own rules hide the field for these answers.
- A required file upload follows the same rule: no answer row means it was added later; a row without a file means the sender left it empty. It was asked of staff before.
- The empty list of a field with no answer row is not written, for an optional field too ([[submitted-form-rows-field-hidden]]).
- Still asked: a record completed now, a field the sender left empty, and a record staff make on Add Submitted Form. A visitor's edit: [[submitted-form-rows-field-hidden]].

Tests: `tests/submitted_form_destination_test.php`.

Related: docs/memory/ui/form-changed-after-answers.md, docs/memory/designer/collection-rows-editor.md
