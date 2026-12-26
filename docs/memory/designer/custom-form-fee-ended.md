---
name: custom-form-fee-ended
description: A form fee that went back (refunded or cancelled order): what Edit Submitted Form, the Paid field of the form views and the submissions API (paid, fee_ended) say; part refund, restore
module: form_payments
---

## What does a record say once its fee went back? (#19560, #19107)
- Every reader asks one rule, `pg_form_payment_ended_sql()` with `pg_form_payment_state()`: `refunded` once the whole amount went back, what gift cards paid included (`commerce/order-refunded-with-card-part.md`), with or without a cancellation; `cancelled` for a cancelled order whose money did not go back or never came; `taken_back`, which reads as `unpaid` ([[custom-form-fee-taken-back]]); else `paid` or `unpaid` by `forms.paid_at`.
- `forms.paid_at` is never cleared: it is the time the fee was paid, history and not the state. A new reader of a fee asks the rule, not that column.

| Fee order | Payment on Edit Submitted Form and Submitted Forms | `paid` field of the views | API `paid`, `fee_ended` |
|---|---|---|---|
| paid | Paid | Paid | true, null |
| paid, a part refunded | Paid (the order screen shows the part) | Paid | true, null |
| whole amount refunded | Refunded | empty | false, `refunded` |
| cancelled, money not back or never paid | Cancelled | empty | false, `cancelled` |
| not paid, or its payment taken back | Unpaid | empty | false, null |

- Before, all but the Submitted Forms list went by `forms.paid_at` alone: a child who dropped out of a school trip and got the fee back still read Paid, stayed on the page's list of paid children, and a cancelled unpaid fee still read Unpaid.

## Where is it read?
- Edit Submitted Form: `pg_form_payment_record()` returns `fee_ended` with the state, and the screen draws the list's own `pg_submitted_form_list_payment_badge()`. Record an offline payment is taken only while the state is `unpaid`, also from a page opened before the order was cancelled.
- The `paid` field of `get_standard_fields_for_view()`: printed (`^^paid^^`), filtered and searched by the classic form views and the designer's widgets. It prints the page's word (`pg_form_standard_shown()`: "Pagado"); the query keeps "Paid", and a filter takes either word (`pg_form_paid_filter_value()`). The rule is a subselect on the order's primary key in the list's own query, so no query runs per row.
- Submissions API: `api_form_submission_select()` reads `fee_ended`. A refund or a cancellation moves the order's `modified_at`, not the submission's `updated_at`.

## When does it read Paid again?
- A cancelled order that is restored reads as before it was cancelled. One whose money went back in full is not restored (`pg_order_restore_refused()`), so its fee stays Refunded.
- A record keeps its one fee order (`pg_form_payment_order_write()`), and no screen charges a refunded fee again on it. The rule reads the order the record points at: pointed at another, paid order, it reads Paid.

## Tested?
- `tests/form_fee_ended_test.php`: the API's answers, and that the select, the record and the `paid` field read the rule.

Related: docs/memory/designer/custom-form-payment-staff.md, docs/memory/designer/custom-form-payment.md
