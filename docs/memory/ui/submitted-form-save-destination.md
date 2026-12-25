---
name: submitted-form-save-destination
description: Where Edit Submitted Form goes after a save when the record's address name changed (only the record's own address in send_to is renamed), and when staff are not asked for a required rows field
module: submitted_form_destination
---

## Which send_to is changed after a save?
- Only the record's own address: `[site folder/][language/]<page>/<old name>` where the page answers for the form's records by name. The last part becomes the new name; the query string, the fragment and a closing slash stay.
- `pg_submitted_form_renamed_send_to()` (pure) reads the address, `pg_submitted_form_page_names_records()` asks the page: a classic form list view page of the form, a designed page whose first record view shows the form (`pg_sw_record_named_on_page()`), or a designed list whose detail page shows it. Both are in `includes/fn/submitted_form_destination.php`.
- Every other address is left as it is: another page, a product, a deeper path or another site that happens to end in the old name. `pg_safe_redirect_path()` still refuses another site afterwards.
- A record getting its first name had no address of its own by name, so nothing is changed. A record left without a name keeps the old address, which leads on ([[submitted-form-overview]]).

## What did it fix?
- The new name replaced the last part of any `send_to` (#20646): a first save opened with `send_to=/home-1` went to `/<new name>`, a 404; so did a save opened from the panel's own list. The fragment was dropped too, and an address with `r=` anywhere in it (`?order=1`) was never renamed.

## When are staff not asked for a required rows field?
- As for every other field on Edit Submitted Form: the record is complete, it holds no answer row for the field (added after the submission was sent) and the list is still empty; or the form's own rules hide the field for these answers.
- A required file upload follows the same rule: no answer row means it was added later; a row without a file means the sender left it empty. It was asked of staff before.
- The empty list of such a field is not written: an empty answer row would read as "asked and left empty", and the next save would refuse it.
- Still asked: a record completed now, a field the sender left empty, a record staff make on Add Submitted Form, and every edit by a visitor, whatever the rules hide.

Tests: `tests/submitted_form_destination_test.php`.

Related: docs/memory/ui/form-changed-after-answers.md, docs/memory/designer/collection-rows-editor.md
