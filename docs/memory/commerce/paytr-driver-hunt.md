---
name: paytr-driver-hunt
description: Bug hunt of the PayTR payment driver: the buyer's name, address and phone cut between letters at PayTR's limits; what read clean
---

## What was fixed?
- The get-token request cut `user_name` (60), `user_address` (400) and `user_phone` (20) with `substr()`, in bytes: a Turkish letter at the limit was split in half and the field was no longer UTF-8. `pg_payment_paytr_token_fields()` now cuts with `mb_substr(..., 'UTF-8')`, so the limits count letters, as PayTR's do. Test: `test_payment_paytr_authorize_cuts_name_and_address_between_letters` in `tests/payment_paytr_test.php`.
- An address over 400 no longer gets that far: the payment is refused with a sentence (`address-text-lengths.md`).

## What read clean?
- The get-token, callback and refund hashes match PayTR's documented field order; `payment_amount` goes in kuruş, the refund's `return_amount` as decimal text.
- The callback: a failed payment is answered "OK" and ignored; installments raise the recorded total (`payment-driver-paytr-installments.md`); the currency is checked against the order's.
- The refund's refusal and unclear answers (`payment-driver-paytr-refund.md`).

Related: docs/memory/commerce/payment-driver-paytr.md
