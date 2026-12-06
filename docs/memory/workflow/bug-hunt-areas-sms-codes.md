---
name: bug-hunt-areas-sms-codes
description: The bug hunt in the SMS one-time codes (2026-12-04, PR #13348): cash-on-delivery code and sign-in code, what was fixed and what was read clean
---

## Which area was it?
- SMS one-time codes: `includes/fn/sms_codes.php`, `sms_code.php`, the code block of `submit_order.php`, the SMS branches of `mfa.php`, `tests/sms_codes_test.php`. PR #13348.

## What was fixed?
- A right cash-on-delivery code was used up by a submit the offer-use check or the stock hold then sent back; the customer had to ask for a new code. The offer check now runs first, and a stock-hold refusal puts the code back (`platform/sms-codes.md`).
- The sign-in step kept showing the code field for a code sent before the contact's mobile number changed, which could only read as expired: `pg_sms_signin_sent()` now compares the number.

## What was read and found clean?
- Hash-only keeping, one use, ten minutes, the fifth miss; a check for another purpose, subject or number leaves the code alone.
- Both sides normalise with `pg_sms_number()`; the queue reference stays near 40 characters; one slot per purpose; rate buckets per subject, number and address; `sms_code.php` token, order and statuses; the COD field's show and required rules.
