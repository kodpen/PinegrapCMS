---
name: privacy-erasure-can-be-finished
description: Finishing a personal data erasure (#21068): sections run on their own, "Finish the erasure", the last mark, state in config_text, the answer, audit lines, retention rules
module: privacy, privacy_erase_state
---

## What happens when a section cannot be erased?
- `pg_privacy_erase_guard()` (`includes/fn/privacy_erase_state.php`) runs each entry of `pg_privacy_erase_tables()` on its own: a failed query, an undefined function or a statement `db_q()` was refused (`pg_db_refused()`) is caught, an open transaction rolled back, and the sections beside it run. The error log gets the section, the error's class and place, never a person's data.
- The erasure is then `unfinished`: the screen names the sections and offers "Finish the erasure", which runs what is left.

## What runs last?
- `'last'` in an entry: 1 what single records are found by, 2 what those are found by, 3 contact and account, 4 `privacy_requests`. A mark runs only when everything under it is done. A new entry on a table `pg_privacy_erase_scope()` reads needs the mark: `tests/privacy_erase_unfinished_test.php` fails without it.
- Before mark 1 the closing steps (webhook queue, unproven requests, the marketing refusals, which need the numbers as they stand); before mark 3 the queue once more; before mark 4 the answer.

## What is kept until it is whole?
- `config_text` `privacy_erase_<16 hex>`, written before each section: record ids, address tokens, who was ticked, rows done, failed sections, the records "Where the name may still stand" lists, the requests answered together. No name, address or number (docs/memory/core/privacy-erasure-kept-list.md). Removed when whole, for a request once it is closed.
- So a request ended in the middle, by the server or a closed page, goes on the same way; the rows of the section it stopped in are counted by the next run.
- One erasure at a time: `pg_privacy_erase_turn()`, a `GET_LOCK` waited for 2 seconds, then "Another erasure is running now. Try again in a minute."
- `pg_privacy_erase_left_match()` finds the kept state by request, contact, account or address. A person found by the address alone is asked for it again (status `address`).

## What does a request do?
- An erasure that a section stops can be finished, also from a privacy request, and the person is told only of what was done: docs/memory/core/privacy-request-erase-and-send.md.
- Without a request: the card "Unfinished erasures" on `privacy_erase.php`.

## How are the rows counted?
- Each press writes an `erase` line with its own rows: `partial` and `left_sections` when something is left, `finished` on the one that ends it. A row is counted once, and `names_left` is whole in each line.

## What does the dry run see?
- "Prepare the answer" and the erase screen call the same sections: each write with a condition no row meets, in a transaction rolled back. One that cannot run is named before anything is erased.

## And a retention rule?
- The row a rule goes by stays, so the next pass takes the record again; `left` in `privacy_rules_state` holds what was counted of it (100 records). One Site Log line a rule names the sections; the pass's audit line has `failed`.

## Tests?
- `tests/privacy_erase_unfinished_test.php`: every entry made to fail in turn, then finished (`tests/helpers/privacy_erase_unfinished_run.php`); the process ended at 15 points and finished by the next, compared with an erasure in one go.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-request-holds-erasure.md, docs/memory/core/privacy-request-answer.md, docs/memory/core/privacy-retention-rules.md

## Where is the code loaded?
- `includes/fn/privacy_erase_state.php` holds `pg_privacy_erase()`, `pg_privacy_erase_run()` and what they keep; `functions.php` does not load it. Each function or screen that calls into it has its own `require_once`; `test_privacy_erase_every_caller_loads_it` fails without one. `privacy.php` keeps the tables, the scope and each table's own step.
