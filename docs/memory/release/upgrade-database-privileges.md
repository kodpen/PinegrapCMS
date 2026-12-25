---
name: upgrade-database-privileges
description: The upgrade screen's "Database privileges" line: how SHOW GRANTS is read (name patterns such as shop\_%, several grants, roles, PUBLIC, partial_revokes) and what a server really lets a user do
module: install_grants
---

## What does the "Database privileges" line answer?
- `install_check_grants()` (`runner.php`) reads `SHOW GRANTS` and two server variables; `pg_install_grants_state()` (`includes/fn/install_grants.php`, pure) decides: "sufficient", a warning naming what is missing of the eight rights the steps need, or "could not be checked". It warns, never blocks.
- Symptom (issue #20959): a user with `ALL PRIVILEGES` on `` `shop\_%`.* `` (phpMyAdmin's "wildcard name") was told that every right, SELECT included, is missing.

## How does a server read the database name of a grant?
- `%` is any text and `_` any one byte (`a_b` does not cover `aéb`, `a__b` does); `\_` and `\%` are the characters themselves. (confirmed 1, 2026-12-25: MySQL 5.7, 8.0, 8.4, MariaDB 10.3, 10.11, 11.4)
- Case counts when `lower_case_table_names` is 0; with 1 or 2 names are compared in lower case. (confirmed 1, 2026-12-25: values 0 and 1)
- MySQL 8 with `partial_revokes` on: the name is taken letter by letter, the backslash too, so `` `shop\_site` `` does not cover `shop_site`; a `REVOKE … ON` line takes rights from those on `*.*`. (confirmed 1, 2026-12-25)

## Are several grants added up?
- Rights on `*.*` and rights on the database are. Two database names of one account that both cover the database are not: the server uses one of them. `SELECT…` on `` `shop\_site` `` and `CREATE…` on `` `shop\_%` `` leaves the user without CREATE. (confirmed 1, 2026-12-25: the same six servers)
- The name without a wildcard wins everywhere. Between two patterns the servers differ: MySQL and MariaDB 10.3 take the later first wildcard and, on a tie, the grant given first; MariaDB 10.11 and 11.4 take the one with more plain characters. The check does not guess: when the patterns give different answers it says "could not be checked".
- A MariaDB role and `PUBLIC` are read as accounts of their own and added. MySQL 8 merges an active role into the user's lines and picks among them differently; a user with a role is never told that a right is missing, only "could not be checked".

## What pins it?
- `tests/install_grants_test.php`: lines as those servers write them, against database names.

Related: docs/memory/release/upgrade-runner-behavior.md, docs/memory/release/database-server-compatibility.md
