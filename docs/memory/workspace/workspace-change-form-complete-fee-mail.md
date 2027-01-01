---
name: workspace-change-form-complete-fee-mail
description: The card that completes a submission of a form with a fee names the e-mail of the fee's product ("Email Page" on Edit Product), sent as completing writes the fee's order; when it goes, when not
module: submitted_form_list_edit, typed_submission_fee, order_completion
---

## When does completing a submission send the e-mail of the fee's product?
- When completing writes the fee's order (`pg_form_finish_staff_owed()`): the order is completed unpaid as an offline payment, and its line e-mails the product's "Email Page" at once (`pg_order_complete_line_email_page()`), before the money is recorded.
- Also from a form that is switched off or keeps no drafts: such a form sends nothing of its own, but its fee's order is written.

## What does the card say?
- "The e-mail of the fee's product goes to the visitor.", after the other lines, in a chain's step and a flow's change too. `pg_submitted_form_completing_sends()` answers it as `fee_page`, asked of `pg_typed_fee_mails_page()`.
- The chain's step carries "E-mails the customer", and the Site keeper after reading the web leaves such a record to a person.
- The store's blind copy of that page is not named: the card tells of no such copy elsewhere either.

## When does it say nothing?
- The product has no page, or its page was deleted. The card asks `pg_order_mail_page_kept()`, which writes no log line; the sending asks the same through `pg_order_mail_page_exists()`, which does.
- The record has its fee's order already, paid, unpaid or not placed; or the answers owe nothing.
- The order would have no billing address. That is the answer connected to the contact's e-mail, else the form's only e-mail answer (`pg_typed_fee_payer()`), never the sender's account: with an address on the account alone the form's own e-mail goes and this one does not. An address given or emptied in the same change counts (`pg_typed_fee_answers()`, its second argument).

## Tried?
- On a sandbox, the card beside the mails a stand-in `sendmail` caught (confirmed 1, 2027-01-01): every case above, a fee read from an answer, a chain, a flow beside it. A fee product that is a gift card mails no code at this moment.

Tests: `tests/workspace_change_form_complete_test.php`, `tests/typed_submission_fee_test.php`, `tests/workspace_change_chain_apply_test.php`, `tests/site_keeper_after_web_test.php`.

Related: docs/memory/workspace/workspace-change-form-complete.md, docs/memory/workspace/workspace-change-form-complete-flows.md, docs/memory/workspace/workspace-change-form-complete-fee-flow.md, docs/memory/designer/typed-submission-fee.md
