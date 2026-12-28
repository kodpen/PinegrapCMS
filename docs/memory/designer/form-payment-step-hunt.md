---
name: form-payment-step-hunt
description: Bug hunt of a form's payment step (2026-12-18): designer fee bounds, fee order billing address, held mail confirmation link; what read clean, what was left
module: form_payment_step
---

## Which area was it?
- `includes/fn/form_payment_step.php` and what it reaches: `custom_form.php`'s fee part, the fee order's completion (`pg_order_complete_from_payment()`), the paid mark and held mails (`form_mails.php`), Record an offline payment on `edit_submitted_form.php`, the designer's Payment rows. `form_payments.php` had its own hunt (`form-payments-hunt.md`); `form_subscription.php` (double opt-in) was read by the newsletter hunt (`core/newsletter-hunt.md`).

## What was fixed?
- The designer's Minimum and Maximum boxes read "1.500,00", "1,500" or "2.000" as 1.5 or 2 (only the first comma became a point, then `parseFloat`), so a bound of 1500 was stored as 150 minor units. `_cfBoxToMinor()` now reads the figure as `pg_parse_amount()` (through `_sdCondFigureNumber()` with the site's decimal point); a negative figure is no bound (`test_form_fee_designer_bounds_read_grouping`).
- A form whose address fields fill the contact's Home address wrote its fee order with no billing address, city or country: `pg_form_payment_contact()` read only the business block. iyzico was sent no buyer address, and the order and receipt showed none. Now the home block is taken, whole, when the business address and city are empty (`test_form_payment_contact_address`).

- A fee form with double opt-in sent its held mail in the payment's request, where `pg_fs_pending_url()` (a per-request static) was empty, so `^^confirm_subscription_url^^` was blank. `pg_cf_form_mails_send_for_record()` now makes the link again (`pg_cf_form_mails_confirm_link()`) while the contact is not yet subscribed (`test_form_mails_paid_record_confirm_group`).

## What was read and found clean?
- Choices, the step's place (before the submit and CAPTCHA, a Payment break in a stepped form), the settle query, the answer outcomes, a resent form (same drawn time) charging nothing, the retry charging the same order, discard forgetting the sent mark.
- Completion: the one-line order adds up (`pg_order_lines_charged()`), offline completes with `paid_at` 0, pending only for methods that may pend, the paid mark once only and after gift cards; Record an offline payment goes through `pg_order_record_payment()`.
- Held mails: recipients read back from the record, the offer key code is the reference code as at submit.

## What was left, and why?
- PayTR returns the visitor to the form page (no checkout page row for a form), which shows the confirmation message, not a next page the form names.

## What does the return address opened a second time show?
- The paid form's confirmation again (#21447): the open payment is forgotten once paid, so its confirmation address and the service's return mode are kept in the session (`software.form_payment_paid.<page id>`, `pg_form_payment_paid_url()`). No second capture, no second mail. Before, a visitor who had paid read "The payment could not be found."
- The booking deposit needs none of this: its open payment is kept until the widget has shown the closing words.
