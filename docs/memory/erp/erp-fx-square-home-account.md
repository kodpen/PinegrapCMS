---
name: erp-fx-square-home-account
description: An ERP account kept in the home currency whose EUR (or other foreign) movements come to zero: what the rates left is written as an exchange difference, each currency on its own
---

## What happens when a home currency account's movements in EUR come to zero?
- What they leave in the home currency is written as an exchange difference, on the date and in the transaction of the movement that brought them there (architect, 2026-12-24, #19399). It is the rule of `erp-fx-square-account.md` for the accounts every web order opens: same row (`fx_square`), same switch (`erp_fx_auto_diff()`), taken back the same way when a movement it counted is cancelled.
- Before, an order of 100.00 EUR invoiced at 1.14 and paid at 1.16, with 30.00 EUR returned at the invoice's rate and paid back at 1.20, read "$1.80 owes you" for good. A supplier's refund did the same the other way round.
- The refund keeps the rate of its day and the till its figure: only the account gets the row.

## Which movements count?
- Each foreign currency is a sum of its own: EUR at zero is settled while USD on the same account is still open. An `fx_square` belongs to the currency of the ledger row it names (`doc_id`), an invoice's difference to the invoice's currency.
- A home currency movement is in no sum and starts nothing. An invoice in EUR paid in home money stays open in the EUR sum, so nothing real is written off as a rate difference.
- With foreign currencies off, a row at rate 1 is home money whatever its code says, as in `erp_fx_money_currency()`: old versions wrote every row under one code (`erp_fx_square_rows()`).
- An account kept in one foreign currency with movements in a second one: only its own currency is settled.

## What about an old balance?
- Nothing is corrected by itself. Edit Account names it in the Balance card, one line for each currency whose movements are at zero, with the amount, gain or loss, the day it would carry and "Write the exchange difference" (`erp_fx_square_lines()`, `erp_fx_square_post()` with the currency).
- The day is the one of the currency's last movement, or the first open day; the line says which (`erp-fx-difference-date.md`). A second press finds nothing to write.
- A currency not at zero has no line, and a sentence under the lines says why: what is left in it is still open.
- Left alone, all of it is written the next time the movements in that currency come to zero.

Tests: `tests/erp_fx_square_account_test.php`. Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-order-invoice-currency.md
