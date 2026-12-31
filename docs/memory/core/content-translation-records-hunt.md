---
name: content-translation-records-hunt
description: Bug hunt of a form record's texts in the translation store, followed from the form to the translated page: edit, restore, delete, import, rows; what was mended, what read clean, what was left
module: translate
---

## What was mended? (#23844)
- An update never ended when a record it waited for was deleted, and the form's later saves opened none: `pg_tr_job_skip_translated()` ([[content-translation-jobs-duplicates]]).
- A correcting import sent only the first record of a request: [[content-translation-record-save-jobs]].
- A record saved while the form's update was open waited for the next save of any record.
- The rows of a Record rows field, records of another form, were never sent with their record.
- The last list of a form deleted: its records' texts stayed in the store without a use ([[translation-record-texts]]).
- A translation answered after its record was deleted or erased was kept for nobody.
- `og:image:alt` of a translated page stayed in the source language where the title was translated: `pg_tr_render_db_words()` names it beside the other metas.

## What read clean? (sandbox, the magazine design, 17 articles, a second language)
- List, record page, its title, description, JSON-LD and both RSS feeds in the second language; an edited title is drawn in the source language until translated.
- Edit, translate, restore: the first translation is read again and no update is opened. Delete: no use, text or translation of the record stays.
- The Translations screen's note about a collection left out, on the Forms group and under an empty search, 1,440 and 390 px.
- The field list under a list widget's switch: the form's 13 text fields, the marks for "not shown" and "only the staff".
- Merging contacts: read, not tried; it writes no answer of a record, so nothing changes in the store.

## What was left?
- Find and Replace and Import Submitted Forms open no update, as before ([[content-translation-record-save-jobs]]).
- Google, Claude and Pinegrap AI were not asked; translations were written by a script.

Related: docs/memory/core/content-translation-overview.md, docs/memory/core/translation-record-earlier-wordings.md
