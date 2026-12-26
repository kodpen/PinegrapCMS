---
name: workspace-change-form-reply
description: An assistant's reply to a form submission and a contact tied to a stored one (form kind, actions reply and contact): the checks, the card, a colleague's answer meanwhile, a failed mail
---

## What do the two actions do?
- `form` has `reply` (field `message`) and `contact` (field `contact_id`), each on a stored submission, alone or as a step of a chain ("tie the contact, then reply"). Both are applied only by a person's press.
- `reply` runs `pg_form_reply_send()`, as Edit Submitted Form's "Send reply". `contact` runs `pg_submission_customer_named()` and `pg_submission_customer_tie()`, as Add a submission's "For the customer".
- The code: `includes/workspace/change_form_reply.php`.

## Not here?
- A paid form's offline payment: it goes through the function an order's payment uses, once the assistant has that kind.

Related: docs/memory/workspace/workspace-change-form-complete.md, docs/memory/api/api-submission-for-the-customer.md, docs/memory/workspace/assistant-chains-overview.md
