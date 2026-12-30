---
name: contact-number
description: A new contact never takes a number used before: pg_contact_insert() is the only INSERT INTO contacts, the kept value in config_text contact_number_highest, its lock, its first value (11.0.464)
module: contact_number
---

## Which number does a new contact get?
- One never used before (#23771): one above the higher of the kept value and `MAX(contacts.id)`, `pg_contact_number_next()` (pure), as accounts do (`core/user-number.md`). The table's own counter is not relied on, and nothing changes it at run time.
- Architect (2026-12-30): a contact's number is never given twice; `pg_contact_insert()` is the only place with an `INSERT INTO contacts`; the kept value is the `config_text` row `contact_number_highest`, without a schema change; the first value counts the numbers of deleted contacts too.
- Read the kept value with `pg_contact_number_kept()`, not `pg_config_text()`, which answers a second contact of the same request with the first one's value.

## Which servers gave a number again?
- MySQL before 8.0 and MariaDB before 10.2.4 keep a table's counter in memory only: after a restart it is `MAX(id) + 1`, so the number of a deleted newest contact came again. Of the supported servers that is MySQL 5.7.

## How is a contact row inserted?
- `pg_contact_insert($set, $parameters)` (`includes/fn/contact_number.php`, loaded with `require_once`, not by `functions.php`): the columns without `id` as a `SET` list, and the values of its `?`. No column list with `VALUES`, no `INSERT IGNORE`, no several rows at once.
- It returns the number. `mysqli_insert_id()` does not know it afterwards: statements of the module come after the insert.
- A failed statement answers 0 where there are parameters, as `db_q()` does; without parameters it ends the request, as `db()` does.
- It works under a `GET_LOCK` named after the database, taken for every contact outside an import. The value is raised before the row is written, so a failed insert skips a number; gaps are normal. Without the lock in 10 seconds it goes on: the primary key refuses a second row.

## What does it cost an import?
- Import Contacts, Import Users and the platform imports call `pg_contact_numbers_ahead()`: the request then takes its numbers in blocks of 1, 2, 4 … 100 (`PG_CONTACT_NUMBER_BLOCK`), so a short file leaves few unused. Someone else's contact made meanwhile is above the block. Not for a request that may roll its contacts back.
- 10,000 contacts through Import Contacts (MariaDB, medians, 2026-12-30): 9.1 s before, 15.7 s with the lock for every row, 9.0 s in blocks. (confirmed 1, 2026-12-30)

## Where does the first value come from?
- Step 11.0.464 writes it once with `pg_contact_number_found()`; a value already kept stays, and only that row is written. It is the highest of `MAX(contacts.id)`, the table's counter, the audit trail's contact lines and the contact numbers in the tables of `pg_privacy_old_tables()`.
- A table that keeps the number of a deleted contact belongs in `pg_privacy_old_tables()`; it then counts here too.
- While none is kept, `pg_contact_insert()` finds the same floor itself: a new site, or a restored backup whose upgrade has not run. Without the `config_text` table nothing can be kept and it is found each time.

## What guards it?
- `tests/contact_number_test.php`: the pure rules, two contacts at once, an import's blocks and a counter that fell back over a faked database, the step run twice, and no insert into contacts outside the module.
- A test that runs a writer over SQLite takes `tests/helpers/contact_insert_stand_in.php`.

Related: docs/memory/core/user-number.md, docs/memory/core/new-contact-keeps-opt-out.md, docs/memory/data/config-table-no-varchar.md
