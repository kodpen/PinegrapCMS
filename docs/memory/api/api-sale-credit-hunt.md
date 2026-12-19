---
name: api-sale-credit-hunt
description: Bug hunt of POST /orders (counter sale) and the customer store credit routes: a completion refusal named an order_items row id as the product, an order number not taken answered 422; what read clean
module: local_order
---

## What was fixed?
- A stock refusal at completion (a till sold the last units between the check and the write) answered `Product 9001: Only 1 in stock.`: 9001 was the `order_items` row id. `pg_local_order_complete()` reads the written lines, whose ids are the rows', while the handler mapped only its own 1..n line ids. Now each stage passes its own map (`api_local_sale_line_products()`); the written lines are read before `pg_local_order_discard()`.
- `local_sale_next_order_number()` failing (the `next_order_number` lock refused) answered 422 on `items`; a till does not retry a 422. The completion now names it `code = 'order_number'` and the API answers 503 `service_unavailable` (`api_local_sale_refusal()`, pure). The counter screen reads only `code = 'completed'`.
- Tests: `tests/api_orders_create_test.php` (`refusal_names_product`, `number_refusal_is_503`).

## What read clean?
- POST /orders: the ERP rights come from `api_load_owner()`'s probed columns (`manage_erp`, `manage_erp_cash`, TINYINT 0/1), so `local_sale_can_cash()` holds for an owner without the cash right; split needs it before the write, a single payment without it is a warning and an open invoice.
- `payment_method` is an enum, `received` and `payment_parts` amounts whole minor units (no `(int)` of a decimal); parts over the total are refused, under it the rest stays owed (by design). The receipt amount equals the invoice's `grand_total`, which the invoice writer refuses unless it matches the order total.
- Idempotency-Key from the bootstrap; the claim (`status = 'incomplete'` conditional update) stops a second completion; stock is taken only after the claim; a refused completion discards the basket.
- Credit routes: the account pick, cards only of the record's accounts (void 404 otherwise), a zero or voided balance 409, `status` from `pg_credit_staff_card_state()` (expired by either date), balance from `pg_credit_open_sql()`, code never answered, schemas match the presenter.

## What was left?
- `LocalSale` does not answer the split payment's owed rest (`result['rest']`); the receipts say what was paid. Not a fault.
