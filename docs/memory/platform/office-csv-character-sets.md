---
name: office-csv-character-sets
description: Which character sets the Character set choice above a .csv or .tsv preview offers: UTF-8 and the guessed page as buttons, every other page this server reads in the "Other" list, how each is named
module: office
---

## Which character sets can a .csv be read in above its sheet?
- Since PR #20330: UTF-8 and the page the file was guessed to be in (for a UTF-8 file the page of the site's own language) are the two buttons, one press away. Every other page the software can read stands in the list beside them, whose resting word is "Other": Windows-1250 to 1258, Shift_JIS, EUC-KR, GB18030, Big5 and Windows-874.
- Why: the guess follows the site's language and country (`core/text-file-code-pages.md`), and a wrong one could not be put right. A Russian price list on a German site showed wrong letters, and no button read it right.
- `pg_office_csv_sets()` is the one list; the answer sends it as `csv_sets`. Only pages this server reads are in it: without `iconv` most of the Windows pages are missing. `pg_office_csv_read()` takes `utf-8` or a page of it; anything else is guessed.
- A file with a byte order mark (UTF-8 or UTF-16) is read by its mark whatever is asked for, as an import reads it: UTF-8 stands alone, with no second button and no list (`csv_sets` is empty).

## How is a character set named?
- By what it is for, then its own name: "Cyrillic · Windows-1251", "Central European languages · Windows-1250", "Baltic languages · Windows-1257". A page many countries use is never named after one of them.
- Windows-1254 is "Turkish · Windows-1254" on a Turkish site and plain "Windows-1254" on any other: it is the guess for Western European languages too, and a German reader is not told of Turkish.

## What does the control do after a pick?
- It says what the sheet is read in: a button pressed, or the page shown in the list with neither button pressed. The focus stays on the control that was changed.
- A choice made while an answer is awaited wins: the older answer is dropped (arrow keys walk the list faster than the server answers). A refused request leaves the sheet, and the list goes back to what it was read in.
- A byte with no letter in the page read shows as U+FFFD, in the two-byte pages too (`pg_csv_country_utf8()`, which marks FF itself: mbstring before PHP 8.1 gives a letter for it in GB18030 and CP950).
- Nothing is stored: the next opening guesses again. "Save as data" in the same window reads the file in the set its sheet is drawn in (`data-csv-read` on the view's box), when that is not the one it opened in (`core/csv-read-in-a-picked-set.md`). The separator picked is not passed on; the import finds its own.
- Tests: `tests/office_csv_test.php`, `tests/csv_picked_set_test.php`.
