---
name: api-idempotency-written
description: A write that is done and then fails before its answer keeps its Idempotency-Key: api_idempotency_written(), status_code 1, the answer function a retry gets, which writes use it, one failed item of a stock batch
---

## What does a retry get when the first call failed after its write?
- Until PR #22893 the failure gave the key back like any other, and the retry sold, paid or issued a second time: one `POST /orders` answered 500 while its answer was read became two orders, two invoices and two units of stock.
- A handler whose second run would write once more calls `api_idempotency_written($function, $args)` right after the write, before its log line. The row gets `status_code = 1` and names the function that answers from what was written; an error or a fatal then leaves it, a success writes the real answer over it, and a retry is answered by that function (`Idempotent-Replay: true`).
- The function answers and ends the request itself. It runs without the handler, so it loads the files the handler loads (`api_orders_create_answer()` needs `includes/fn/local_order.php`); arguments are plain values.
- Used by the stock change of one product, the counter sale, gift cards, store credit, the stock transfer, goods sent again, and the ERP's receipts, expenses, cash transfers and cheques. An update that a second run finds already done (a cancel, a paid expense) needs none. Not covered: a failure in the middle of the write itself.

## And a stock batch that fails at its third item?
- `POST /products/inventory` ends no batch for one item: a failure there is that item's `failed`, the items before it keep `ok`, and the key keeps the whole answer.
- Before PR #22893 the call ended there, and the retry adjusted the items before it a second time. `api_inventory_apply()` lets a batch's failed query be thrown (`$write_log` false); the single-product call answers it itself.

## How was it tried?
- On a sandbox with a forced failure right after each write, and for the batch with another session holding one product's row past the lock wait: written once, the retry answered 200 or 201 with the usual fields. Tests: `tests/api_idempotency_test.php`, `tests/api_inventory_test.php`.
