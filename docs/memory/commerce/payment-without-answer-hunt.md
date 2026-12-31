---
name: payment-without-answer-hunt
description: Bug hunt of a payment the service did not answer: pressed again, another method, a late message, cancel, deposit, renewal, invoice; what was fixed, what read clean, what was left
module: payment_unanswered, payment_earlier
---

## What happens around a payment whose outcome nobody knows yet?
- The rules: `payment-lost-answers.md`, `payment-unanswered-mark.md`, `payment-stripe-two-calls.md`, `payment-asked-before-close.md`.
