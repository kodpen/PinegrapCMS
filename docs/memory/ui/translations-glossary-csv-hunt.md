---
name: translations-glossary-csv-hunt
description: Bug hunt of the Translations screen's Glossary tab and its CSV import and export (2026-12-20): what was fixed, what read clean, what was left
---

## What did the hunt cover?
- The Glossary tab of `translations.php` (table, "Search the glossary", "Add a term", the term dialog, the remove form), the glossary posts of `translations_action.php`, how terms reach an engine (`includes/translate/context.php`), and Import CSV / Export CSV (`pg_tr_csv_import()`, `pg_tr_csv_export()` in `includes/translate/jobs.php`).
