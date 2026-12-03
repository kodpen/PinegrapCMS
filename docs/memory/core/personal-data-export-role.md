---
name: personal-data-export-role
description: Who may export whom in the personal data export: pg_privacy_export_allowed() over pg_privacy_export_check_users(), the accounts holding the person's addresses too (bug hunt 2026-12-03)
module: privacy_export
---

## Who may export whom?
- `pg_privacy_export_allowed()`: the sessions screen's rule. An administrator exports anyone; others themselves and users of a strictly lower role. A person with a higher or equal account is refused with a notice, the download too.

## Which accounts are checked?
- `pg_privacy_export_check_users()` (`includes/fn/privacy_export.php`): the person's accounts and those whose `user_email` is one of the person's addresses without being tied to them (a contact opened by id that has an administrator's address). They are checked, not exported, as the erasure checks them (`personal-data-erasure.md`).
- Used by `pg_privacy_export_build()` (the export screen and an information answer's file) and by an information request's Gather (`pg_privacy_request_gather()`).

## Why?
- Bug hunt of 2026-12-03: the pack reads every address found, so a manager exporting such a contact got the administrator's orders, mail and requests, while the check looked only at the tied accounts.
- Test: `tests/privacy_export_test.php` (`test_privacy_export_checks_accounts_holding_the_address`).

Related: docs/memory/core/personal-data-export.md, docs/memory/core/personal-data-erasure.md
