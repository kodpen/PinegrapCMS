---
name: form-answer-both-places
description: A form that opened a support request: "Answered" follows the newest word of the submission and of the request, and a reply from the Reply card or the API is written into the request too
module: form_reply
---

## When is a submission with a support request "Answered"?
- The newest word of both places decides, in their order in time: a published comment or reply on the submission, a mail that came in to the request, an answer that left from it (architect, 2026-12-24, reading `workflow/decisions-made-product-303.md`). One expression, `pg_form_answered_sql()`: the pill, the "Not answered" toggle, the dashboard's Reply row and the API.

## What does a reply from the Reply card do to the request?
- It is shown in the request's conversation as an answer that was sent, and the request goes to "Waiting for the customer". The customer gets one e-mail.
