---
name: erp-held-deposit-speed
description: How the deposits an ERP account holds are read for the lists, the statement and the credit limit, what it costs in a large shop, and the SQL that was tried and dropped (#21761)
---

## How are an account's deposits read?
- Once: `erp_held_deposit_read()` takes the deposits, what closed them, what documents took and the differences, each with its day, and `erp_held_deposit_worth()` works out any day from them. The statement reads once for all its days.
- A list of accounts (`erp_held_deposit_position_sql()`): the sum of the rows is SQL, and the deposits' part of the exchange differences stands in it as figures (`CASE erp_accounts.id WHEN ...`), read by a query of its own over the accounts that have a difference (`erp_held_deposit_differences_by_account()`).
- `erp_held_deposit_rows()` groups what was given back by deposit in one derived table.
- Why: `erp_cash_transactions.transfer_pair_id` names the deposit and has no index. Asked for one deposit after another, each cost a pass over all the account's till rows.

## What does it cost? (2026-12-26, MariaDB 10.11 / MySQL 8.0.46)
- An account of 20,000 movements, 300 deposits: the position 6.0 s / 7.3 s before, 33 / 30 ms now; as a list reads it 6.0 s before, 102 / 116 ms now.
- The Accounts list with two such accounts under a credit limit: 21 s before, under 1 s now. Edit Account with 30 deposits: 1.9 s, now 0.5 s; the reconciliation letter's screen 3.1 s, now 0.4 s.
- 3,000 accounts of 40 movements: 372 / 409 ms before, 212 / 192 ms now.

## What was tried and dropped?
- One SQL expression with the give-backs in a derived table: quick for one long account, but a page of 50 small accounts took 1.7 s on MySQL 8 (7 ms before) and the Accounts list did not end on MariaDB, which worked the derived table out again for each account. Measure a change here with both kinds of shop, on both servers.

Tests: `tests/erp_held_deposit_test.php` holds the reading to the old SQL (`tests/helpers/held_deposit_old_sql.php`). Related: docs/memory/erp/erp-held-deposit-readers.md, docs/memory/erp/erp-fx-two-positions.md
