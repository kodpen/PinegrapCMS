---
name: erp-paged-account-list
description: ERP > Accounts reads 100 rows a batch from the server (#17940): the source and its gate, how amounts, credit limit and e-document notes are searched, the figures over the list, the collation trap
module: erp_account_list
---

## How is ERP > Accounts drawn?
- `erp_accounts.php` prints the first 100 rows; the next come from `list_table_rows` as the list scrolls. The source is `pg_erp_account_list_source()` (`includes/fn/erp_account_list.php`), listed in `pg_list_table_definitions()`; the Excel export uses it too.
- Before, `erp_accounts(array())` read and printed every account: with 12,000 accounts and a 128 MB `memory_limit` the screen ended in "Allowed memory size exhausted" (#17940). Now that page is about 300 KB in 0.1 s, however many accounts there are.

## Who may read a batch?
- `pg_erp_account_list_allowed()` is `validate_erp_access()` as an answer: that function prints an error page and refuses a read-only user's POST, and every later batch is a POST. ERP on, and a role below 3 or `manage_erp`; the accountant's read-only right reads.

## Which figures are of every account?
- The counts in the Show filter (`pg_erp_account_list_counts()`), whatever the list is narrowed to or searched for. Over their credit limit is counted in SQL (`pg_erp_account_list_over_sql()`, the twin of `erp_credit_state()`'s `over`; change both together).
- Not ready for e-documents is the provider's own PHP rule, so the active customer cards are walked 2,000 at a time and only ids are kept (12,000 accounts: about 0.06 s). The walk runs when the screen opens, for that filter and for a search; plain scrolling skips it (`pg_erp_account_list_page()`).
- E-mail address is not the contact's: `erp-account-contact-address.md`. Postal address is not the contact's: `erp-account-postal-address.md`, walked like the e-document cards.

## What does the search find?
- What the row shows, as in the browser before: name, tax number, city, type and side by label, "Over limit" and its sentence, the missing e-document fields, and amounts as written ("1.234,56", "$5.260", the foreign figure). Amounts are built in SQL with `FORMAT()` and the panel's separators.
- The account's e-mail address and phone number too, which no column shows: a caller who gives a number is found, however it was typed or stored (`pg_phone_search_column()`, `ui/list-search-phone-number.md`).

## Which traps did it meet?
- A literal with an introducer (`_utf8mb4 X'2c'`) has the character set's default collation and fails beside `FORMAT()` with "Illegal mix of collations", since the site's connection collation is `utf8mb4_unicode_ci`. Plain quoted literals take the connection's. The `mysql` client does not show it: its connection is `utf8mb4_general_ci`.
- `db_q()` reads every `?` as a placeholder, also inside a literal, so a `?` in a currency symbol is left out.
- `send_to` is written out from the filter: on a later batch `REQUEST_URL` is `api.php`.

Tests: `tests/erp_account_list_test.php`.

Related: docs/memory/ui/server-paged-lists.md, docs/memory/ui/list-table-erp-lists.md, docs/memory/ui/list-table-driver.md
