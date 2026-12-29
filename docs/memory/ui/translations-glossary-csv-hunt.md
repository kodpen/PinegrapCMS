---
name: translations-glossary-csv-hunt
description: Bug hunt of the Translations screen's Glossary tab and its CSV import and export (2026-12-20): what was fixed, what read clean, what was left
---

## What did the hunt cover?
- The Glossary tab of `translations.php` (table, "Search the glossary", "Add a term", the term dialog, the remove form), the glossary posts of `translations_action.php`, how terms reach an engine (`includes/translate/context.php`), and Import CSV / Export CSV (`pg_tr_csv_import()`, `pg_tr_csv_export()` in `includes/translate/jobs.php`).

## What was fixed? (PR #17064)
- A glossary term after a tag, spelled with `&` or parted by `&nbsp;` in an inline text was not sent to the engine (`translations-screen-glossary.md`).
- Export CSV wrote a text ending in a backslash so that Import CSV ran it into the next row, losing that row's translation (`translations-screen-csv-import.md`).
- Import CSV wrote a Windows-1254 file's Turkish translations cut at the first non-ASCII letter, and refused tab and CR files (`translations-screen-csv-import.md`).

## What read clean?
- The glossary posts: manager gate and token, empty term and missing translation refused with the dialog reopened, the duplicate check and its scopes, the remove form outside the table, the return view and tab.
- The table and dialog escaping (`h()` on every value and `data-*`), `lang`/`dir` on term and translation, the search (data attributes, never markup), the dialog's reset on Add and fill on Edit.
- The import counts (written, unchanged, skipped, stale, rejected), the line numbers of rejected rows, the formula guard and unguard, a file without hash or translation column refused before any write.

## What was left?
- Google's keep protection (`pg_tr_keep_patterns()`) misses a kept term with `&` or `&nbsp;` in inline markup: issue #17068.
- A UTF-16 file (Excel "Unicode Text") was refused as having no hash column; fixed by issue #17099 (`translations-screen-csv-import.md`).

## What happens to a translation handed back for a text changed meanwhile?
- The old wording keeps its `translation_strings` row with no use. The CSV import, `POST /translations` and its state endpoint count it as stale and write nothing (`pg_tr_strings_by_hash($hashes, true)`, #23143); before, it was counted as written and showed on no page.
