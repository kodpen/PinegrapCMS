---
name: privacy-erasure-as-deletion
description: Erasing a person's data removes what deleting the account removes: the account step runs the deletion's own list, and a test compares the two functions
module: privacy
---

## What is the rule?
- Erasing a person's data removes what deleting the account removes.

## Where is it kept?
- `_pg_privacy_erase_apply_user()` (`includes/fn/privacy.php`) runs `pg_user_doors_close_queries()` (`includes/fn/user_write.php`), the list `pg_user_delete()` runs: a table added there needs no second line in the erasure.
- What else the deletion removes is an entry of `pg_privacy_erase_tables()` a line of the account step, or an entry's own step (`_pg_privacy_erase_apply_<entry>()`), as the stock requests' (`_pg_privacy_erase_apply_stock_notify()`).

## Which test holds it?
- `test_privacy_erase_account_takes_what_a_deleted_account_takes` (`tests/privacy_engine_hunt_test.php`) reads the calls and the tables of `pg_user_delete()`; one the erasure lacks fails there.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-engine-hunt.md, docs/memory/core/user-write.md
