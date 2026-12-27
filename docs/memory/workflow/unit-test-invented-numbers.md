---
name: unit-test-invented-numbers
description: Which telephone numbers and server addresses a test, a sample file or a tool may carry: one invented form, 0555 555 55 55 counting up, and addresses of the documentation ranges; the test that keeps it
---

## Which mobile number does a test use?
- `0555 555 55 55` (`905555555555`, `+90 555 555 55 55`). Where a test needs a second, different number it counts up in the last digits: `0555 555 55 56`.
- A number of fives alone is no number to the duplicate search of contacts (`pg_contact_phone_key()`): a test of it uses `0555 555 55 56`.
- A number that must share digits with another keeps those and is otherwise of the form (`0532 555 22 33` beside `0532 111 22 33`). A test about an operator's prefix or the length keeps both.

## Which IP address does a sample bounce mail use?
- One of a documentation range: `192.0.2.0/24`, `198.51.100.0/24`, `203.0.113.0/24` (`tests/fixtures/mail_dsn/*.eml`).

## What does the test hold?
- `tests/invented_numbers_test.php` reads the text files under `tests/` and `tools/`. It accepts every Turkish mobile number with three equal digits or three that count up or down after the operator's prefix, so the older `0532 111 22 33` and `0532 123 45 67` pass too. New tests use the form above.
- It does not read landlines, other countries' numbers, SQL dumps, or IP addresses outside the sample mails (`8.8.8.8` stands in tests about public addresses).
