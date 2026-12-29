---
name: list-import-goes-on
description: Import Contacts and Import Users cut off (time limit, closed connection, restart) go on from the row reached: Continue, Begin Again, Give Up, the kept files, the log of each row, no row twice
module: list_import_run, list_import_run_rows, list_import_run_screen, list_import_run_erase
---

## What does the person see?
- An import that ends in one go shows nothing new and keeps nothing.
- One that was cut off stands above the form of Import Contacts / Import Users with Continue and Give Up. The same file sent again asks: Continue (the first time's choices stay in force) or Begin Again (every row anew by the choices made now, today's rules for people on file).
- Where the server fixes `max_execution_time`, the import stops itself at 70% of it between two rows and says to raise it, with a link to Continue (`pg_list_run_time_over()`, #22989). `request_terminate_timeout` shorter than it still cuts.
- A second tab, or the file sent while the import still runs, is told that it runs. Same file: same content, person and screen.
- Done, but the connection was lost before the result was seen: the file sent again shows that result instead of importing twice (`pg_list_run_unseen()`).
- The result's figures, reasons and line numbers are of the whole file.

## What is kept, and where?
- `data/list_imports/<token>.json|rows|log|lock`, never served (confirmed 1, 2026-12-25); no table or column. `rows` holds only the columns read, so an unread one (a password) is written nowhere.
- Removed when done or given up, else 7 days after the last row (`PG_LIST_RUN_KEEP`; `pg_list_run_sweep()`, each import and `job.php`). Only the person who started it is offered it, behind the screen's own gate.
- The rows are kept as UTF-8 and the set they were read in in `json` (`read`), so Continue asks no character set. The same file sent again in another set offers Give Up in place of Begin Again (`pg_list_run_same_set()`): the rows kept are of the first set; the other kinds keep both.
- Without a writable folder the import runs as before and cannot go on.

## How is no row written twice?
- The log gets `["b", line]` before a row, `["d"]` after it, and each change of the result as it happens (`pg_list_run_note()`); reading it again gives the totals. A change the interrupted row noted before counts once when the row is done over.
- The interrupted row looks for what it wrote: the noted contact or account, else a newer one of the same person with the same text values and no audit line of another request (`pg_list_run_contact_made()`). Groups, list opt-outs, audit lines and rights are completed, not repeated.
- A new write in a row needs its note and a check for the row done over.
- A contact or account deleted meanwhile is not made again (`pg_list_run_gone()`).
- A row that cut the import off twice is left and named by its line.
- "New Account" e-mail: noted before it is sent and never sent again; users whose e-mail was cut are named as not known.
- Joins are announced once a group after the file; a group cut in its announcement is named, not repeated.
- Give Up and Begin Again first write the audit lines and announce the joins still owed.

## What of an erasure of personal data?
- Entry `list_imports` of `pg_privacy_erase_tables()`: rows naming the address, in any cell, are emptied, and rows still to come without any address too (nothing tells whose they are); the result names them. An import that runs stops at its next row and can be continued. When: `erasure-waiting-imports.md`.

## What stops Continue?
- A changed date order of the site: the remaining dates would be read the other way round.

## How was it tried?
- Each SQL send and file write of small imports was made the last one (`strace -e inject=…:signal=KILL:when=N`), then continued.
- Key codes and submitted forms go on too (`list-import-key-codes-and-forms.md`), and products (`list-import-products.md`).

Tests: `tests/list_import_run_test.php`.

Related: docs/memory/core/contact-import-group-joins.md, docs/memory/core/import-users-hunt.md, docs/memory/ui/record-import-engine.md, docs/memory/core/record-import-erasure.md
