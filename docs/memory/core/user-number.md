---
name: user-number
description: A new account never takes a number used before: pg_user_insert() is the only INSERT INTO user, the kept value in config_text user_number_highest, its lock, its first value (11.0.345)
module: user_number
---

## Which number does a new account get?
- One never used before (#18332): one above the higher of the kept value and `MAX(user_id)`, `pg_user_number_next()` (pure). The table's own counter is not relied on, and nothing changes it at run time.
- The kept value is the `config_text` row `user_number_highest`. Read it with `pg_user_number_kept()`, not `pg_config_text()`, which answers a second account of the same request with the first one's value.
- The two highest numbers an account could reach are nobody's: `PG_SITE_KEEPER_ID` (the Site keeper) and `WS_POLL_NOBODY` (anonymous polls). `pg_user_insert()` stops before them and `pg_user_number_found()` does not count them (`workspace/site-keeper-actor.md`).

## How is an account row inserted?
- Only through `pg_user_insert($columns, $values)` (`includes/fn/user_number.php`, loaded with `require_once`, not by `functions.php`): both lists as SQL text without `user_id`; it returns the new number and ends the request on a failed query.
- Callers: `create_member_user()` (every sign-up, a provider's too, order completion, imported authors), `pg_user_create()` (Add User, the /users API, an invited accountant), `import_users.php`, the installer's administrator.
- It works under a `GET_LOCK` named after the database. The value is raised before the row is written, so a failed insert skips a number; gaps are normal. Without the lock in 10 seconds it goes on: the primary key refuses a second row.

## Where does the first value come from?
- Step 11.0.345 writes it once with `pg_user_number_found()`; a value already kept stays. Only that row is written. Its two reads of `information_schema` are not a join (`data/information-schema-no-join.md`).
- While none is kept, `pg_user_insert()` reads the same floor itself: the installer's first account, or a restored backup whose upgrade has not run. Without the `config_text` table nothing can be kept and it is read each time.
- Columns are chosen by name and type (`pg_user_number_column()`). A new integer column named `…_by` or `…_user` that holds something else (a date) goes on its exception list, or the first value of a site is far too high.

## What guards it?
- `tests/user_number_test.php`: the pure rule, two sign-ups at once over a faked database, and no `INSERT INTO user` outside the module.

Related: docs/memory/core/user-write.md, docs/memory/data/config-table-no-varchar.md
