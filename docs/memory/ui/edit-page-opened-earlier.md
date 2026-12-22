---
name: edit-page-opened-earlier
description: Edit Page saved from a form opened earlier keeps the folder, name, texts, comments and robots settings changed meanwhile; the "_was" fields, what is still posted (#17900, #18013)
---

## What was the symptom?
- The Edit Page form posts every value it was opened with. A page moved to a private folder in another session went back to the public folder when a form opened before the move saved a new title: open to every visitor, nobody told (issue #17900).

## What does the save do now?
- The form carries hidden `<field>_was` fields, the stored values on opening (`pg_page_form_was_fields()`, `includes/forms/page_form.php`). At the start of the save `pg_page_form_keep_unmoved($_POST, $stored)` sets every field whose posted value equals its `_was` to what is stored now, so the access check, the folder errors, the SEO staleness test, the home page check and `pg_page_form_folder_write()` all read the kept value.
- Fields: name, folder, search, sitemap, noindex, nofollow, home, style, mobile_style_id; title, description, promoted keywords, comments, canonical address, noarchive, snippet length (`pg_page_form_page_fields()`); type, layout type and the type's settings. Home and the styles only for roles below 3, noindex and nofollow only when their columns exist: the fields the user is shown.
- A field changed on the screen is written as posted, also when somebody changed it meanwhile. A form without `_was` fields (opened before the update) saves as before. No conflict message.
- A kept value is written raw (an emptied text stays empty); a field stored as posted is left as posted.
- `pg_page_form_same_value()` compares: CRLF is LF, an empty box is 0 (not for the snippet length), the space between tags does not count in a custom form's two messages (CKEditor lays it out anew).
- While comments are off their switches are compared as the screen draws them, or turning comments on would store the hidden ones off.
- A kept title or description keeps its stored "Write with AI" mark (`pg_page_form_kept_ai_fields()`).
- An unticked box is missing from the post and reads as `'0'` (`pg_page_form_was_value()`), so pass switches as `'0'` when off (`page_home` is `yes`/`no` in the table).

## And a draft?
- Folder is the draft's publish folder (`pg_page_draft_publish_folder()`), compared and kept the same way. An untouched Folder leaves the `page_drafts` row as it is, also when its folder is in the Recycle Bin and the screen shows the root folder instead.
- Published while the form was open: the page stays in the folder it was published to.

## And a save that is refused?
- `add_fields_to_session()` reads `$_REQUEST`, not the changed `$_POST`: the form comes back with what was posted and the first opened `_was` values, so the next save still keeps an untouched folder.
- The picker is given the opened folder as the stored one while it is untouched (`$kept_form_folder`): one sent to the bin meanwhile stays selected. Otherwise the browser posts the first folder of the list as if it had been chosen.

## What is still written as posted?
- Parts of a page type: `edit-page-type-opened-earlier.md`.

## Where are the tests?
- `tests/page_form_opened_earlier_test.php`.

Related: docs/memory/ui/edit-page-type-opened-earlier.md, docs/memory/ui/page-form-refused-save.md, docs/memory/ui/binned-folder-kept-on-edit.md, docs/memory/designer/page-drafts.md
