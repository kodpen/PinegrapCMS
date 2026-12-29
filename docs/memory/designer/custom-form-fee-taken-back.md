---
name: custom-form-fee-taken-back
description: A form fee whose order had Take Back Payment Received reads Unpaid on every screen, filter and in the API; what a record reads once its fee order is deleted (form_fee_ended_<order id>)
module: form_payments
---

## What does a record say once its fee's payment was taken back? (#21309)
- Unpaid, on every screen, filter, export and in the API, until the payment is recorded again. Before, it went on reading Paid, as `forms.paid_at` stays.
- `pg_form_payment_ended_sql()` answers `taken_back`: the record was paid, its order has `paid_at` 0 and a total to pay. `pg_form_payment_state()` turns it into `unpaid`; the API gives `paid` false and `fee_ended` null.
- `pg_form_payment_unpaid_where()` (the Unpaid button, so Export too) keeps these records with those never paid. "Record an offline payment" on Edit Submitted Form is offered for them again.
- A refund or a cancellation wins over it. A card payment taken by a gateway cannot be taken back.

## Does it change what the form gave?
- No. What was given stays, and `forms.paid_at` stays as the day of the first payment. Rules that count a fee once paid (`pg_cf_answers_where()`, one answer a person) go by that column on purpose.
- What is still to be given asks `pg_form_payment_taken_back_sql()`. An order with nothing to pay (total 0) is not taken back there either, as `pg_order_payment_settled_sql()` has it.

## What does a record say once its fee order is deleted?
- What it said before: `delete_order_locked()` keeps the rule's answer (`taken_back`, `refunded`, `cancelled`) in `config_text` as `form_fee_ended_<order id>`, which the rule reads when the order row is gone. Before, all of them read Paid again. A fee that stood keeps no row and goes by `forms.paid_at`.
- An order deleted before #21309 left no such row: its record still reads by `forms.paid_at`.
- The rule needs no check for `config_text`: its migration step comes before the fee columns.

## Which rule may `get_file.php` ask?
- `pg_form_payment_ended_sql()` calls the refund rule and through it `ecommerce.php`, `card_charge.php` and `transfer_payment_known.php`; it runs only where `functions.php` is loaded.
- `get_file.php` has none of them: `includes/record_files.php` asks `pg_form_payment_stands_sql()`, the same answer (paid, or not) written out with no call. Before #23170 a file on a page filtered by Paid ended in "Call to undefined function" (500).
- Change both together: `tests/order_refund_state_test.php` runs them on the same records.

## What does it cost?
- 20,000 records with a fee (sandbox, MariaDB): a page of 100 rows 0.8 to 0.9 ms; the Unpaid count 8 to 89 ms, as each fee's order is now asked; the Paid field over all unchanged, about 70 ms (confirmed 1, 2026-12-26).

Tests: `tests/order_refund_state_test.php` (one fee through its life, on SQLite), `tests/form_fee_ended_test.php`, `tests/custom_form_payment_test.php`.
Related: [[custom-form-fee-ended]], docs/memory/core/form-paid-link.md
