---
name: submitted-form-import-status-words
description: Import Submitted Forms reads the status column in every panel language, case and accents aside; another word is imported as incomplete and its line is named
module: submitted_form_list
---

## Which status words does the import read?
- The export writes `lang('Complete')` / `lang('Incomplete')`, so the import knows both words of every offered panel language, whichever the panel speaks now: `pg_submitted_form_import_status_words()` (`includes/fn/submitted_form_list.php`).
- Symptom before (#17999): only "Incomplete" and the current panel language's word were known and anything else was complete, so a file exported in Turkish and imported in English turned incomplete records complete, and entered them in an open application programme.
- The list is written out, as reading every language pack for two words costs about 80 MB. `tests/submitted_form_list_test.php` lays it against each offered pack: a new panel language fails until its two words are added.
- Case and accents are dropped on both sides (`pg_transliterate_to_ascii()`, then lower case): TAMAMLANMAMIŞ and "unvollstandig" are read.

## What happens to an empty cell or another word?
- An empty cell is complete, as is every row of a file without the export's record columns.
- Another word ("Pending") makes `pg_submitted_form_import_complete()` null: the row is imported as incomplete, so it enters no programme, and the warning names its line and the word. The contacts import does the same with a word that is not yes or no (imported as no, and named).

## Are there other words in the export that depend on the language?
- No. The record columns' headings are fixed names (`pg_submitted_form_export_columns()`), fields go by `form_fields.name`, dates are figures, and answers are written as stored. The Excel export has the same status words.

Related: docs/memory/ui/submitted-form-import-export.md, docs/memory/core/application-entry-paths.md
