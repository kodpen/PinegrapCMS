---
name: address-columns-exact-collation
description: Addresses of returned mail, application reviewers and Workspace blocked senders sit in exact columns (utf8mb4_bin): how readers fold them, and the MariaDB subquery cache trap
module: mail_bounces, mail_bounce_report, application_reviewers
---

## How do the three columns compare an address?
- Owner (2026-12-25): exactly. josé@ and jose@ are two addresses in a lookup, a join and the unique keys `idx_address` and `uniq_program_person`. Before, a bounce of one stopped the mail to the other, and a juror invited under one took the other's row (#20466).
- `utf8mb4_bin`: letter case counts in SQL too, so the code folds it. The writers store lower case (`pg_mail_bounce_address()`, `pg_application_reviewer_add()`).
- Owner (2026-12-25), the same for `ws_mail_blocks.value`, an address or a domain, key `uq_block`: with jose@ blocked, josé@ read as blocked already and could not be blocked.

## How does a reader look an address up?
- `mail_bounces`, given addresses: `pg_mail_bounce_address_sql($spellings)`. An old row may hold a capital letter that is not Latin (Ş), so an address with such letters is compared with the row's `LOWER()` too, without the index. The personal data export and the erasure read it through `_pg_privacy_export_in()`.
- `mail_bounces`, a contact's column: `pg_mail_bounce_suppressed_sql()`, `pg_mail_bounce_status_sql()`; old rows come through the alias list ([[mail-bounce-key-spelling]]).
- `ws_mail_blocks`: `ws_mail_block_value_sql()`. A domain is stored in its xn-- form; the spelling in letters and a capital letter that is not Latin are looked up for old rows ([[mail-blocks]]).
- `application_reviewers`: `pg_email_address_sql('email', …)`. Every row was written lower case from the start.

## Why does no subquery name the contact's column?
- MariaDB remembers the answer of a subquery that names an outer column, under that column's own collation. `EXISTS (… address = LOWER(contacts.email_address))` in a select list or beside an OR gave jose@ the answer of josé@ (MariaDB 10.11, default settings). SQLite has no such cache, so a unit test does not show it.
- So: `<exact form of the column> IN (SELECT mail_bounces.address …)`. The left side is `CONVERT(… USING utf8mb4) COLLATE utf8mb4_bin`, the column's own form. With `CAST(… AS BINARY)` on both sides the index is not used: 52 s on 20,000 contacts and 20,000 records, against 0.05 s.

Related: docs/memory/core/address-columns-joined-exactly.md, docs/memory/core/social-sign-in-address-match.md
