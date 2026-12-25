---
name: custom-form-fee-record-deleted
description: Deleting a submitted form whose fee order is unpaid: the order goes with it, what stays, the question and its e-mail switch, what each door does, a payment that comes for a deleted record
module: form_fee_delete
---

## What happens to the fee order when its record is deleted?
- Architect (2026-12-25): a deleted record's own unpaid fee order goes with it, whoever may delete the record. Before, it stayed open: the customer could still pay for something that was gone, and staff saw an unpaid order nobody could place.
- Placed and unpaid: cancelled through `process_order_cancellation()`, the reason "The submitted form {code} was deleted.". Never placed (`incomplete`): `delete_order()`, as nobody can cancel an open order; a Site Log line names the record's code.
- Paid, partly paid (an ERP receipt, gift cards, a part given back) or being paid: never touched. The order's Audit trail gets "Submitted form is gone" with the code.
- `pg_form_fee_delete_kind()` decides; the order is read again under the cancel's lock, and an open one under the payment's (`pg_payment_order_lock()`). The cancel's UPDATE asks `paid_at = 0` (`$ask['unpaid_only']`), and Payment Received waits for the lock.

## What does the question say?
- One record: "Its unpaid fee order is cancelled with it."; for an offline payment also that the money may already be on its way. Several (Delete Selected, Delete All Forms): the counts of what goes and what stays.
- The switch "Tell the customer by e-mail" (`tell_customer`, on) only where the cancel would send one. Before, a cancel always e-mailed.
- An order's number, id and link are for people with the order right only.

## What does each door do?

| Door | E-mail | Asks the payment service |
|---|---|---|
| Edit Submitted Form | the switch | yes |
| Delete Selected, Delete All Forms | the switch | no: a started payment stays, counted and linked |
| The sender, on the site | no, told on the page | yes |
| Somebody else, on the site's record page | as every cancel | yes |
| API (`notify_customer`, answer `fee_order`) | when asked | yes |
| Workspace assistant | no | yes |
| Rows deleted with a record, undone import, erasure, retention | no | no |

- A record whose sender leaves it is there still: `$ask['of_form']` lets it name the order, no "Submitted form is gone" is written, and `reason` words the cancel (`core/record-leaves-its-account-whole.md`).
- A new door passes `$fee_ask` to `pg_submitted_form_delete()` (left out: no e-mail, no service asked) and reads `pg_form_fee_delete_results()`.

## What of a payment that comes for a deleted record?
- The form's payment step starts none (`pg_form_payment_record_gone()`), and a visitor back from the service finishes none: the service is asked, and money it took is told to the staff.
- The service's message goes the way of a payment for a cancelled order (`pg_payment_notify_outcome()`): the order is not completed, one alert says to refund it. One that was pending on a placed order is recorded and alerted.
- `pg_form_fee_record_gone()` knows it by the Audit trail's line `record_deleted` on the order, as the order itself carries nothing.

## Tested?
- `tests/form_fee_delete_test.php`.

Related: docs/memory/designer/custom-form-payment.md, docs/memory/designer/custom-form-fee-ended.md, docs/memory/data/submitted-form-delete-thread.md, docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/payment-asked-before-close.md
