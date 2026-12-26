---
name: csv-read-in-a-picked-set
description: A CSV read in the character set a person picks (PR #20428): the order (byte order mark, pick, UTF-8, guess), what a wrong pick does, the refusal naming the line, what the reader says it read (Read as)
module: core, office, unspaced_text
---

## In which order is a CSV's character set decided?
- `pg_csv_open($path, $error, $encoding, $read)` and `pg_csv_utf8_handle($handle, $encoding, $read)` (`includes/fn/core.php`): 1. a byte order mark (UTF-8 or UTF-16), whatever was picked; 2. the person's pick; 3. a file that is all UTF-8; 4. the guess from the site's language ([[text-file-code-pages]]).
- With no pick (`''`) every caller reads as it did before there was one.
- A file with a UTF-8 mark that is not all UTF-8 is read as without a pick: its UTF-8 lines stay, the others are guessed.

## Which sets can be picked?
- `utf-8` and those of `pg_office_csv_sets()`, the one list, which the preview's Character set choice shows too (`platform/office-csv-character-sets.md`), in either case of letters (`pg_csv_picked_set()`). UTF-16 is not in it: such a file is read by its mark.
- Any other name is refused (`set`), never guessed, for a file with a mark too.

## What does a pick do to a file that is all UTF-8 without a mark?
- The pick wins: UTF-8 bytes picked as Windows-1252 are read as other letters ("é" as "Ã©"), as the preview shows them, or refused when a byte has no letter there. The bytes cannot tell that the person is wrong. A file of plain ASCII reads the same in every set.
- Every line is read in the picked set, one that would be UTF-8 by itself too. The guess keeps such a line, so a file with two sets in it is better read without a pick. Such a file has no reader of its own.

## When is a pick refused?
- When the file cannot be in that set (`letters`): a byte with no letter there, a two-byte letter cut in half, or a line that is not UTF-8 with UTF-8 picked. The whole file is read before the first row is handed over, so there is never half an import.
- It is read and copied a block of whole lines at a time (`pg_csv_picked_handle()`), never held whole; a file of one endless line is.
- `pg_text_set_strict()` (`includes/fn/unspaced_text.php`) checks the bytes of the two-byte sets itself: mbstring's own check differs between PHP versions.
- `pg_csv_open_message($error, $read)` has the sentence for each refusal; `$read['line']` is the first line of the file that fails, counted by LF, CRLF or a lone CR.

## What does the reader say it read?
- `$read` (`pg_csv_read_state()`): `encoding` (`windows-1252`), `source` (`mark`, `pick`, `utf-8`, `guess`; `answer` for a feed whose server named it), `error` and `line`.
- `pg_csv_read_text($read)` is the sentence for a screen, "Read as Windows-1252"; '' for a file read as UTF-8 or by its mark, and for a refused one.

## Who passes a pick, and who shows the sentence?
- "Save as data" in a channel's preview window, for a .csv or .tsv: `encoding` with `import_read` (`workspace_wtables.php`), sent when the set the sheet is drawn in is not the one the file opened in. `ws_wtable_import_file_table()` hands `set` on.
- The confirmation keeps the rows already read, so its write needs no set; it shows the sentence. Nothing is kept for the next file.
- The import forms with a "Character set" choice ([[csv-set-on-import-forms]]) and the importers that hold bytes ([[csv-set-byte-readers]]). A supplier feed's own choice (`commerce/supplier-feed-character-set.md`), and `encoding` of the API's `workspace.tables.import` (`workspace/workflow-tables-import.md`) and `workspace.messages.file.office` (`api/workspace-office-file-api.md`).

Tests: `tests/csv_picked_set_test.php`
