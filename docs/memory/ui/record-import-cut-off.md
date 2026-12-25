---
name: record-import-cut-off
description: Correct existing records cut off: Continue, the same file sent again, Give Up, and how a new line is added once and whole (PR #20709)
module: record_import, record_import_screen, submitted_form_writes
---

## What does the person see?
- Import Submitted Forms names an unfinished correction above its form, with Continue and Give Up.
- The same file sent again: its preview says so and offers Continue; confirming the preview begins again and ends the first correction (`pg_record_import_cut()`, by the file's SHA-256, form and person).

## What does Give Up do?
- `pg_record_import_give_up()` ends the run where it stands. Only a line cut off in its write is finished, so no record is left half made. The restore file is made again of the lines that are done; one downloaded before stays known.

## How is a line written once?
- A record that holds the line's values is saved again, which finishes it (`pg_record_import_written()`).
- A new line: its reference code is kept in the state (`adding`) before the record is made. `pg_submitted_form_create()` given that code writes the record begun to its end, unless somebody has saved it since. Before, a cut there lost the line or left a record with half its answers.
- A value another correction added since the preview is left out and named.

## Which value does a new record get?
- Also the one that names it: the key column fills its field. Before, a new pupil had no pupil number, and the same file added them again.

Tests: `tests/record_import_test.php`.

Related: docs/memory/ui/record-import-engine.md, docs/memory/core/list-import-key-codes-and-forms.md
