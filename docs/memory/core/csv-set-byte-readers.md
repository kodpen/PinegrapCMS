---
name: csv-set-byte-readers
description: The "Character set" pick in the importers that hold a file's bytes (accounting, bank, short links, notes, translations, product drafts): one shared reader, its order, what takes no pick
module: core, unspaced_text, short_link_redirects
---

## Which function reads bytes in a picked set?
- `pg_csv_bytes_utf8($bytes, $encoding, $read)` (`includes/fn/core.php`), in the order of `pg_csv_open()`: a byte order mark, the pick, valid UTF-8, the guess ([[csv-read-in-a-picked-set]]). It answers null for a refused pick; the sentence is `pg_csv_open_message($read['error'], $read)`.
- An importer that holds a file's bytes calls it, never `pg_text_file_encoding()` by itself.

## Which importers use it?
- Accounts import (`erp_import_to_utf8()`): "Read as …" stands in the Summary of the mapping step; the staged file is UTF-8 already, so later steps read no set.
- Bank statement (`erp_bank_csv_lines()`): the notice on the column screen. The statement keeps its lines as UTF-8. A workbook is told by its extension and takes no pick. It reads no camt XML, MT940 or OFX. UTF-16 with a mark is read since then too.
- Import Short Links (`pg_short_link_csv_text()`): in the result. UTF-16 without a mark, told by its NUL bytes, counts as marked, as no set that can be picked has them.
- Import notes (`ws_note_import_text()`, `ws_note_html_decode()`): over the preview's rows.
- Translations > Import CSV keeps `pg_csv_utf8_handle()` with the pick; a refused file opens its window again with the reason, the set and the tick.

## Why is the pick for notes only for files that are not UTF-8?
- One pick goes for every file of an upload, and a zip mixes files of several programs: a valid UTF-8 file stays UTF-8, whatever was picked.
- A page saved as .html is read in the pick before the set its `<meta>` names. Evernote, Keep, Notion and OneNote are formats that say their set.
- One file that cannot be in the set refuses the whole upload, naming the file and the line; the window comes back with the files and the pick.
- The pick is kept in the stage (`encoding`), as each batch reads the files again.

## Why have the bulk product drafts no choice?
- They are made by `/create product`, a command with no form (`workspace/workspace-bulk-sources.md`). The message over the drafts says "Read as …", and nothing is a product before Apply. The way out of a wrong guess is a file saved as UTF-8, or Import Products, which has the choice.

## How is the next importer kept from forgetting it?
- `tests/csv_set_on_import_forms_test.php` walks every caller of the shared readers and of the guess: each has the choice or stands among the left out with its reason. A feed and the API routes: `tests/csv_set_of_feeds_and_api_test.php`.

Related: [[csv-set-on-import-forms]], docs/memory/core/text-file-code-pages.md
