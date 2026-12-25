---
name: erp-cash-row-pair
description: erp_cash_transactions.transfer_pair_id has two uses: the other half of a transfer between tills, and on a receipt or payment the deposit it gives back; who writes and reads each (#20387)
---

## What does `transfer_pair_id` on a till row mean?
- It depends on the row's `doc_type`; no reader may take it without asking.
- `transfer`: the other half of a transfer between two tills. `erp_post_transfer()` writes it, `erp_api_cash_transfer_row()` reads it.
- `collection` and `payment`: the till row of the deposit this movement gives back, 0 on every other one (`erp-held-deposit.md`). `erp_held_deposit_tie()` alone writes it, `erp_held_deposit_tie_sql()` alone reads it; it answers 0 for a transfer.
- Architect (2026-12-25): the second use is accepted instead of a new column, with one writer, one reader and a name of its own outside.

## How do the API and exports name the deposit's tie?
- `gives_back_receipt_id` of a receipt, never a transfer pair. No file lists the column.

Tests: `tests/erp_held_deposit_test.php`.

Related: docs/memory/erp/erp-held-deposit.md, docs/memory/erp/erp-cheques.md
