---
name: csv-set-on-import-forms
description: The "Character set" choice of the panel's import forms: one shared select, how the pick reaches the reader, where a form says which set a file was read as, which importers have none yet
module: core
---

## Which import forms ask for the character set?
- Import Products, Import Submitted Forms, Import Key Codes, Import Email Campaign Profiles, Import Shipments, Import Payments, the record import and a data table's import: each reads its file through `pg_csv_open()` ([[csv-read-in-a-picked-set]]).
