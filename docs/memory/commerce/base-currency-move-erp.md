---
name: base-currency-move-erp
description: Base currency move, the ERP's part (BC4, #18581): which tables, how a batch is cut, who is refused meanwhile and where, foreign currency switched on, documents of the new base at a rate that is not 1
module: base_move_erp
---

## What is converted?
- The rules are the architect's: `erp/erp-base-currency-move.md`. The tables and columns are one list, `pg_base_move_erp_tables()`: `code` (an empty currency gets the old code), `rate`, `plain` (a figure in the base, rounded also to 0), `unit` (a cost or a figure without a currency, never 0).
- A new ERP column kept in the base is added to that list, or the move leaves it in the old base.
- An expense's net is its converted total less its converted tax. An account's `balance` and `balance_fc` are added up from the converted ledger, last. A till's balance is in its own currency and is not written.
- `erp_product_costs` has no `id`: its writes name `key` = `product_id`.
- A figure or a rate the columns cannot keep at the rate refuses the move when it is opened.

## Who may write in the ERP meanwhile?
- Nobody, from the opening of the move until this part is through. `erp_tx_begin()` (`includes/erp/ledger.php`) asks `pg_base_move_erp_refusal(true)`: every writer of an amount comes through it. It returns false and `erp_tx_error()` gives the sentence; a new writer reports that text, not one of its own.
- The record is read with a shared lock, so a move is opened only after the entries under way are committed. That is why the part counts its rows off at its first batch, not at the opening.
- A request that began before the change (its `BASE_CURRENCY_CODE` is the old one) is refused afterwards too.
- What is kept as it was worked out waits as well: the accountant pack, a reconciliation letter by e-mail, the order profit pass.
- An automatic invoice of an order paid meanwhile is refused like one with a missing address: the bell and the Site Log name the order, somebody issues it. A repeating invoice or expense keeps its date for the next run.
- Reports opened in these seconds or minutes add both bases.

## What about a document already drawn in the new base?
- It keeps the value it was booked at, so its rate is not 1. `erp_document_in_base()` (`includes/erp/fx.php`) says whether a document's own figures are its base figures: a reader that turns a document into the base asks it, not the code. Only on a shop whose ERP the job carried over (`pg_base_move_erp_carried()`): a base changed without the move left rates to the old base there.
- Paid later it posts its exchange difference, and a return copies its rate.

## How does the part end?
- With a row of the old base in the ERP (an incoming e-document does not count) `config.erp_fx_enabled` becomes 1 and the old code joins `erp_fx_currencies`; the column is 64 characters on older sites, so the new base gives way when it is full.
- One Site Log line and one `erp_audit_log` row (`detail`: rows per table, `fx` = switched on by the move).
- A pack for days up to the move says "Converted figures" on its Summary sheet (`pg_base_move_erp_note()`, from the record of the last move only).

## How is a batch kept small enough?
- Almost every row has values of its own, so a batch is cut by its JSON (`PG_BASE_MOVE_ERP_BYTES`, 48,000), not by the number of rows.

## How was it tried?
- 45,000 rows, InnoDB and MyISAM, rates 0.8, 41.375, 0.02417, two runs at once, killed 9 to 14 times, two requests posting receipts throughout, one begun before the change: every row once, balances equal to their rows, the trial balance equal to the sum of the rounded rows (2026-12-23, sandbox). Without kills 5 s.

## What is left open?
- `erp_account_prices` are converted by the catalogue's part. `erp_accounts.credit_limit`, `erp_cost_rates.fixed` and the ERP's bounds in settings are still in the old base: the settings' part.

Tests: `tests/base_move_erp_test.php`.

Related: docs/memory/erp/erp-base-currency-move.md, docs/memory/commerce/base-currency-move-parts.md, docs/memory/erp/erp-money-and-currency.md
