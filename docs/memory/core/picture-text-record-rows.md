---
name: picture-text-record-rows
description: A saved record, product or product group writes the waiting rows of the pictures in its rich texts and sends their words to translation, as a page save does; which texts are read
module: picture_translation, translate
---

## When does a picture in a blog post start to wait for its translation?
- At the save of the record, no longer at the first visit in another language: `pg_tr_records_saved()` and `pg_tr_owner_auto_saved()` (`includes/fn/translate.php`) hand the saved rich texts to `pg_picture_tr_page_saved()`, after the item's own translation job. So every save that opens such a job does it, with no line in the screen.

Related: docs/memory/core/picture-text-auto-rows.md, docs/memory/core/content-translation-record-save-jobs.md, docs/memory/core/content-translation-owner-save-jobs.md
