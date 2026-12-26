---
name: erp-fx-two-positions
description: The exchange difference of an ERP account with a held deposit: two positions, the ordinary rows and the deposits, each at zero by itself; old combined differences, doc types, speed (#21606)
---

## When is an account that holds a deposit at zero in a currency?
- A held deposit with its give-backs is one position, the ordinary rows with what documents took of the deposits (at the rate the deposit was taken at) are the other. Each has its exchange difference written when it comes to zero by itself (architect, 2026-12-26).
- Before, a deposit of 100.00 EUR taken at 40 and an unpaid rent of 100.00 EUR at 50 cancelled out: 1,000.00 was written as a difference, and the statement said 4,000.00 "without the deposits" for a rent of 5,000.00.
- All deposits of a currency on an account are one position: the first of two given back waits for the second.

## Who says so?
- `erp_fx_positions()` (`includes/erp/fx_positions.php`), 'own' and 'held'. It is asked by the commit (`erp_fx_square_settle()`), the Balance card, its button and the home value of a receipt (`erp_home_receipt_base()`). `erp_fx_square_position()` is the sum of all the rows: never judge "at zero" by it.
- An account without a deposit in the currency has 'own' alone, and home currency money is in neither.

## How are the differences told apart?
- By `doc_type`: `fx_square` (all rows; no deposit there, or from before), `fx_square_own`, `fx_square_held`. A query for differences names all three.
- `erp_held_deposit_squared_sql()` counts `fx_square` and `fx_square_held`: the ordinary one says nothing about a deposit.

## What moves a position without a ledger row?
- A part set against an invoice or taken off it, and the mark put on or off. `erp_settlement_write()` and `erp_fx_positions_mark()` note it in `$GLOBALS['_erp_tx_taken']`, and the commit settles it.
- An allocation taken off takes back the ordinary difference that counted it, as a cancelled movement does. Marking a movement takes back the difference of the position it leaves.

## What about a difference written the old way?
- `erp_fx_square_mixed()` finds it: an `fx_square` written while a deposit was held, with no moment since at which both positions were at zero.
- Never taken back by itself. The account's next movement, in any currency, or "Take the exchange difference back" on the Balance card turns it round by a row on the difference's own day, the first open day when that is locked. The old row is not touched.

## How fast is it?
- 20,000 movements and 200 deposits on one account (measured 2026-12-26, MariaDB 10.11 and MySQL 8.0.46): the two positions 65 to 75 ms, as the deposits are read once (`erp_held_deposit_in_currency()`).
- The SQL of the lists, `erp_held_deposit_position_sql()`, reads the account's till rows once for each deposit: 2.6 s and 3.2 s there, 0.3 s with 20 deposits. `transfer_pair_id` has no index. The statement asks it once for each day of a difference.

## Which trap does MariaDB hold?
- A derived table inside a subquery cannot name the outer row (`Unknown column 't.id'`); MySQL 8.0.14 and SQLite take it, so the unit tests stay green.

Tests: `tests/erp_held_deposit_test.php`. Related: docs/memory/erp/erp-held-deposit-readers.md, docs/memory/erp/erp-fx-square-account.md, docs/memory/erp/erp-fx-square-home-account.md
