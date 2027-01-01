---
name: typed-submission-fee
description: A submission staff type in on Add Submitted Form for a form with a fee: its fee order is written unpaid as an offline payment, what waits until the payment is recorded, which other ways in write none
module: typed_submission_fee
---

## What happens to the fee of a submission typed in by staff? (#19108)
- "Save and Complete" on Add Submitted Form writes the fee order at once, completed and unpaid, with the method Offline Payment, whatever the form or the store offers a visitor. "Record an offline payment" on the record then records the cash; there is one way to record a payment and no "Paid in cash" tick (architect, choice 1 of the issue).
- Before, the record got no order: its Payment cell was empty, the Unpaid filter left it out and nothing could record the money.
- The Summary card names the fee before the save, in the shop's base currency; a fee taken from a field says so with its bounds.
- No order is written for a form without a fee, a product priced 0, a typed 0, answers whose rules hide the amount's field, a record saved for later (until it is completed: `custom-form-payment-step.md`), or while Commerce is off.
- A typed amount left empty, unreadable or outside the bounds is refused on its field, as on the site; a missing payment method never is.

## Who is the order for?
- Billing comes from the answers of the fields connected to the contact (`form_fields.contact_field`), the business address or else the home address. The order has no user and no contact: `forms.user_id` is the member of staff, and the order must not stand among their own.
- No legal document is kept with it: nobody accepted one. No account is opened for the payer: a fee product that sells folder access rings the bell for staff instead.

## What waits, and what is sent?
- The form's e-mails, its e-mail campaigns, its WhatsApp message and its support request wait until the payment is recorded (`pg_form_payment_mark_paid()`, `custom-form-mails.md`), and then go whatever "Send notification e-mails" said at the save: the record keeps no such choice.
- "Send notification e-mails", off by default, decides here about the receipt of the fee's order and about `form.submitted`, announced at once (`api/form-submitted-source.md`).

## Which other ways in write no fee order?
- The API's and the Workspace assistant's create and a record made in the Page Design Studio write none. Completing a saved record does ("Convert Complete" on Edit Submitted Form, the list's Status, a change card: `pg_form_finish_staff_fee()`). Import Submitted Forms and the content import write none either: they bring in history.

## Where is it in the code?
- `includes/fn/typed_submission_fee.php`: `pg_typed_fee_check()` before the record is written, `pg_typed_fee_write()` after it, `pg_typed_fee_text()` for the line on the screen. `add_submitted_form.php` calls them; the order's columns are `pg_form_payment_order_write()`'s.
- Tests: `tests/typed_submission_fee_test.php`.

Related: docs/memory/designer/custom-form-payment.md, docs/memory/designer/custom-form-payment-staff.md, docs/memory/ui/submitted-form-add-delete.md
