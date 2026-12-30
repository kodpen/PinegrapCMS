---
name: form-payments-hunt
description: Bug hunt of a designed form's fee (includes/fn/form_payments.php, 2026-12-06): the over-large typed amount fixed, what was read clean, what was left
module: form_payments
---

## Which area was it?
- `includes/fn/form_payments.php` and `tests/custom_form_payment_test.php`: the fee setting's shape, `pg_form_fee()`, the one-line fee order, the paid mark, the staff state. The payment step (`form_payment_step.php`) was read only where it calls this file.

## What was fixed?
- A visitor-typed amount on a form with no maximum (or one set very high) was taken however large. Past 2147483647 minor units the order's insert failed on a strict MySQL server (the record saved, "The payment could not be started"), or the total was stored cut to the INT limit and charged as that.
- A figure past the PHP integer range wrapped into an arbitrary amount on the cast. `pg_form_fee()` now rounds as a float first and refuses anything past `pg_order_amount_max()` as `above_max` (`test_form_fee_field_refuses_more_than_an_order_holds`).

## What was read and found clean?
- Rounding: `round()` on the parsed figure, never an `(int)` cut; grouping read through `pg_parse_amount()`; negative, zero and unreadable figures are `no_amount`; a one-value list is its value.
- The setting's clean, encode and decode; min/max swapped when reversed; the designer sends whole minor units.
- The order's columns fit their widths (billing 50/100, `products.name` is 100 so the line's name fits); no tax or shipping on top; offline only when the form and the store allow it; a record keeps its first order on a retry, and the session lock serialises a double click.
- The paid mark: once only, gated on the order's own `paid_at`, mails and `form.paid` only for a record marked by the call.

## What was left, and why?
- A fee order the customer deletes from My Account (or staff delete) leaves `forms.order_id` pointing nowhere: the record stays "Unpaid" with no order to record a payment on. Clearing it belongs in `delete_order.php`, outside the hunt's file; not reported as an issue because the record is truthfully unpaid.
- The other way round, a record deleted with its fee unpaid takes its order with it: `custom-form-fee-record-deleted.md`.
- A product-price fee whose product is deleted reads price 0 and the form asks for no payment (`pg_form_payment_settings()` in `form_payment_step.php`): behaviour as documented ("a product priced 0 asks for no payment"); not changed.
