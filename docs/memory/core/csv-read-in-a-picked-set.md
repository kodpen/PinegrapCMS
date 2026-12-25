---
name: csv-read-in-a-picked-set
description: A CSV read in the character set a person picks: the order (byte order mark, pick, UTF-8, guess), what a wrong pick does, the refusal naming the line, what the reader says it read (Read as)
module: core, office
---

## In which order is a CSV's character set decided?
- `pg_csv_open($path, $error, $encoding, $read)` and `pg_csv_utf8_handle($handle, $encoding, $read)` (`includes/fn/core.php`): 1. a byte order mark (UTF-8 or UTF-16), whatever was picked; 2. the person's pick; 3. a file that is all UTF-8; 4. the guess from the site's language ([[text-file-code-pages]]).
- With no pick (`''`) every caller reads as it did before there was one.

## Which sets can be picked?
- `utf-8` and those of `pg_office_csv_sets()`, the one list, which the preview's Character set choice shows too (`platform/office-csv-character-sets.md`), in either case of letters. UTF-16 is not in it: such a file is read by its mark.
- Any other name is refused (`set`), never guessed.

## What does a pick do to a file that is all UTF-8 without a mark?
- The pick wins: "Łódź" picked as Windows-1252 is read as other letters, as the preview shows it, or refused when a byte has no letter there. The bytes cannot tell that the person is wrong. A file of plain ASCII reads the same in every set.
- Every line is read in the picked set, one that would be UTF-8 by itself too. The guess keeps such a line, so a file with two sets in it is better read without a pick.

## When is a pick refused?
- When the file cannot be in that set (`letters`): a byte with no letter there, a two-byte letter cut in half, or a line that is not UTF-8 with UTF-8 picked. The whole file is read before the first row is handed over, so there is never half an import.
- `pg_csv_open_message($error, $read)` has the sentence for each refusal; `$read['line']` is the first line of the file that fails.

## What does the reader say it read?
- `$read`: `encoding` (`windows-1252`), `source` (`mark`, `pick`, `utf-8`, `guess`), `error` and `line`. `pg_csv_read_text($read)` is the sentence for a screen: "Read as Windows-1252".

## Who passes a pick?
- "Save as data" in a channel's preview window, for a .csv or .tsv: `encoding` with `import_read`, sent when the set above the sheet is not the one the file opened in. The confirmation keeps the rows already read, so its write needs no set; nothing is kept for the next file.
