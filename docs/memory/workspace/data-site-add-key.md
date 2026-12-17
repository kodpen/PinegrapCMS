---
name: data-site-add-key
description: An add from a site page sent again after a lost answer is the same add (#16057, issue #16036): the key, the store it is kept in and how long, the repeat's answer, pg_data.js's one resend
module: data_site
---

## Why is there a key?
- An add whose answer was lost after the row was written (a phone changing network) reached the page as `network`; the page sent it again and a second row was written (bug hunt 2026-12-17, issue #16036).
- Architect (2026-12-17): an add sent again is the same add; no schema change; update and delete stay as they are.

## What does the server do with it?
- `add` takes an optional `key`: 16 to 64 characters of `A-Z a-z 0-9 _ -` (`pg_data_rows_add_key()`); anything else is refused `invalid` before anything is written. No key: an add as before.
- After the row is written, its answer (`id`, `revision`, `spent`) is kept by `pg_data_rows_add_keep()` under `pg_data_rows_add_slot()`: a SHA-256 of the table, the visitor and the key.
- The visitor (`pg_data_rows_add_visitor()`) is a signed-in member's account (`member:<id>`, so a new session of theirs still finds it) or, signed out, the token's binding (the visitor cookie). The same key from another visitor or for another table is a new add.

## Where is it kept, and how long?
- In the API's short-lived store `api_idempotency`, as `app_id` 0 (no API application has id 0), `status_code` 201, `response` the kept answer. No table or column of its own.
- Found only while younger than a token's life, `PG_DATA_ROWS_TOKEN_TTL` (7,200 s), counted from the first add; `api_maintenance_purge()` (job.php, daily) deletes the rows after a day.
- A store that cannot be read or written never refuses a write: the add goes on as before (`pg_data_rows_add_kept()`, `pg_data_rows_add_keep()` catch and give up).

## What does an add sent again get?
- `pg_data_rows_add_repeat()` runs in `data_rows.php` before the address limit is counted: with a token of the table for this visitor and a kept answer for the slot, it answers 201 with the first row and `repeat: true` (`spent: true` again when the first said it). It writes nothing and counts on no limit, the address's or the rules'.
- Two copies sent at the same moment can both write: the key is kept after the write, not reserved before it.

## What does pg_data.js do?
- Every `add()` sends a key: the page's `add(cells, {key})`, else 32 random characters (`addKey()`, from `crypto.getRandomValues`).
- On `network` it waits `retryMs` (1,500 ms) and sends the same body once more by itself; if that fails too, the refusal carries `key`, and `add(cells, {key: error.key})` sends it again as the same add. The answer has `repeat: true` when the server knew the add.
- `update` and `remove` carry no key and are not resent: an update names its revision (`changed_meanwhile`), a delete sent again answers `not_found`; the script's header says so.

## Where is it tested?
- `tests/data_rows_add_key_test.php`: the key's check, the slot per table and visitor, the repeat's answer, the repeat asked before the address limit. `tests/data_rows_script_test.php`: the key sent, one resend under the same key, the key on the refusal, no key on an update.

Related: docs/memory/workspace/data-site-writes.md, docs/memory/workspace/data-site-script.md, docs/memory/api/api-idempotency-key.md
