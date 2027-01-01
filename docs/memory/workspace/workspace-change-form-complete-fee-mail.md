---
name: workspace-change-form-complete-fee-mail
description: The card that completes a submission of a form with a fee names the e-mail of the fee's product ("Email Page" on Edit Product), sent as completing writes the fee's order; when it goes, when not
module: submitted_form_list_edit, typed_submission_fee, order_completion
---

## When does completing a submission send the e-mail of the fee's product?
- When completing writes the fee's order (`pg_form_finish_staff_owed()`): the order is completed unpaid, and its line e-mails the product's "Email Page" at once, before the money is recorded.

Related: docs/memory/workspace/workspace-change-form-complete.md, docs/memory/workspace/workspace-change-form-complete-flows.md, docs/memory/designer/typed-submission-fee.md
