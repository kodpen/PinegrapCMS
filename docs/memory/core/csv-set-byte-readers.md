---
name: csv-set-byte-readers
description: The "Character set" pick in the importers that hold a file's bytes (accounting, bank, short links, notes, translations, product drafts): one shared reader, its order, what takes no pick
module: core
---

## In which order do the importers that hold bytes decide the character set?
- A byte order mark, then the person's pick, then valid UTF-8, then the guess: the order of `pg_csv_open()` ([[csv-read-in-a-picked-set]]).

Related: [[csv-set-on-import-forms]]
