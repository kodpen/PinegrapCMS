---
name: rich-text-team-record
description: Which filter a record's rich text prints through on the site: the team's when sender and last writer are of the team, else the visitor's; imported and given records, the places that follow
module: rich_text_record
---

## Which filter does a stored rich text answer of a record go through when the site prints it?
- The rule looks at the sender (`forms.user_id`) and the last writer (`forms.last_modified_user_id`). Both of the team: the `staff` profile, so `class` and the styles stay and links are not marked. Anything else the `visitor` profile ([[rich-text-profiles]]): no sender, no last writer, a deleted account, a member who wrote it since.
- Every path that makes a record writes its sender as its last writer too, so a record the team never edited passes.
- A record the Import screen made counts as sent by the team: a row of `import_items` (kind `record`) names it, and it was sent before the import ended. The last writer is asked as for any other. Without the row it is a visitor's.
- Architect (2027-01-01): this rule; its price is that a visitor's text the team worked on later is filtered as before. Symptom fixed (#24204): an article the team wrote lost its classes on the site and its links inside the site were `nofollow`.

## Who is of the team?
- `pg_submitted_forms_manager($person, $page_id, $page_folder)`, the one definition, Edit Submitted Form's too: role Manager or above, or the forms right and the edit right on the folder of the form's page.

## How is it asked?
- `includes/fn/rich_text_record.php`, loaded by who prints: `pg_record_rich_text_profiles($form_ids)` for a list (one query for the records, one for the people not met before, the folder right once a person and form), `pg_record_rich_text_profile($form_id)` for one, `pg_record_rich_text_rows($data_rows)` for the rows `pg_sw_index_form_data()` reads (`rich_profile`).
- Measured on a sandbox (2027-01-01), a list of 100 records by five people: 137 to 143 queries for the classic page, 6 to 15 for the designed list; it grows with the people, not with the records.

## Which places follow it?
- Form item view, form list view, confirmation screen, the designed record and list widgets (also in an e-mail), a field of a referenced record (texts of several records in one value: the team's only when all are), the feed's full text, the Fediverse article.
- Not: order, shipping, billing and product form answers, the signed document, a form's prefill, and what a visitor or the Site API stores. Saving is filtered as before, whoever types in the site's form.

## What happens to the text when a record is given to an account?
- Its rich text answers are written through the visitor's filter in the same transaction (`pg_record_rich_text_given()`), whoever the account is; plain answers and office-use fields stay. A text that is filtered already is not rewritten, so a signature's hash holds.
- A new place that writes `forms.user_id` on an existing record calls it (`pg_record_give_claimed()` brings the transaction); `tests/rich_text_record_test.php` fails for one that does not.

Related: [[rich-text-profiles]], [[custom-form-rich-text]], docs/memory/platform/import-records.md
