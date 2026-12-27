---
name: picture-text-record-rows
description: A saved record, product or group writes the waiting rows of the pictures in its rich texts and upload fields and sends their words to translation, as a page save does; which texts are read
module: picture_translation, translate
---

## When does a picture in a blog post start to wait for its translation?
- At the save of the record: `pg_tr_records_saved()` and, for a product or product group, `pg_tr_owner_auto_saved()` (`includes/fn/translate.php`) hand the saved rich texts to `pg_picture_tr_page_saved()`, after the item's own translation job. Every save that calls them does it, with no line in the screen.
- With "Translate on save" off the row alone is written, so the Translations screen shows the picture before anybody opened the page. With it on and an engine ready, the picture's words get their own job (`file:<id>`).
- Before #18797 the row came only with the first visit in another language, and nobody sent the words, as a visit opens no job.

## For whom?
- Only a user id above 0 (`pg_picture_tr_item_ready()`), on a site with a language a picture is drawn in. Who calls: `content-translation-record-save-jobs.md`, `content-translation-owner-save-jobs.md`; never a visitor's submission.

## Which texts are read?
- A record: the rich text areas of the complete record of the form this user saved last (`last_modified_user_id`, stamped by every save), as a caller names the form only. Fields switched out of translation are left out, and so is a form no page draws translated. It is the same read that asks whether a page draws the form (`pg_tr_records_saved_sql()`).
- Its upload fields too (#22019): a file of Files there that has words, a post's cover, waits from the save on, read by the same query (`file_id`). A file uploaded for the record (`attachment` 1) does not: a language's picture is an ordinary file of the folder, which would open to more people than the upload.
- A product or group: `full_description` and `details` of an enabled one, taken from the read its translation job made (`pg_picture_tr_item_texts()`); with no job, one read by id.
- Texts naming no picture of the site ask nothing further.

## What still waits for the first visit?
- A picture uploaded into a record's own upload field, a product's own picture (`image_name`), an offer's or a calendar event's text, and the saves the two files above list as not hooked (imports, bulk edits, a Workspace change that sets no file).

## Where is it tested?
- `tests/picture_translation_records_test.php`: both saves on a fake database layer, with "Translate on save" on and off, nobody signed in, no picture.

Related: docs/memory/core/picture-text-auto-rows.md, docs/memory/core/content-translation-record-save-jobs.md, docs/memory/core/content-translation-owner-save-jobs.md
