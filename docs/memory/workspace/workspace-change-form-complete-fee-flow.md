---
name: workspace-change-form-complete-fee-flow
description: The card that completes a submission with a fee names the e-mail of a live flow on the fee's order (order.created, order.product_ordered): when sure, when only possible
module: submitted_form_list_edit, typed_submission_fee, order_ship_mark
---

## Does completing a submission that owes a fee start a flow on a placed order?
- Yes. Completing writes the fee's order completed and unpaid, which announces `order.created` and `order.product_ordered`; a flow on either runs at the next tick of `job.php`, before the money is recorded, and e-mails the order's billing address.
- Also from a form that is switched off or keeps no drafts, as its fee's order is written too.
- Before #24192 the card said nothing of it: a person pressed Apply and the payer was written to unannounced.

## What does the card say?
- The words of a flow on the form itself, said once for both: "An automation flow e-mails the visitor." when one mails at every run, else "An automation flow may e-mail the visitor." (`workspace-change-form-complete-flows.md`).
- `pg_submitted_form_completing_sends()` gives it in the same `flow`, so a chain's step is marked "E-mails the customer" for a sure one, and the Site keeper after reading the web leaves the record to a person for either.

## What is known before the order exists?
- What the start tells of a fee's order: it follows no other order, the product's id and name, one unit. `pg_submitted_form_flow_graph_told()` (pure) answers a Condition on one of these with the run's own `ws_flow_condition_value_holds()` and takes it out of the graph: a follow-up of another product is not named, one of the fee's product is sure.
- A Condition on anything else (the order's number, a total a "Read a record" box reads), a Wait, sending hours or marketing leave it at "may".

## When does it say nothing?
- A paused flow or a draft, one that mails the team alone, a record with its order already, a fee of 0, a form without a fee, an order without a valid billing address (`pg_typed_fee_payer()`, an address given in the same change counts).
- An SMS or WhatsApp box is not named, as elsewhere on the card.

## Tried?
- On a sandbox, the card beside the mails a stand-in `sendmail` caught after Apply and a job tick (confirmed 1, 2027-01-01): every case above but sending hours, SMS and WhatsApp. Nothing is written as the card is drawn; with 300 live flows that each hold a Condition it took 31 ms.

Tests: `tests/workspace_change_form_complete_test.php`.

Related: docs/memory/workspace/workspace-change-form-complete-fee-mail.md, docs/memory/workspace/workspace-change-form-complete-flows.md, docs/memory/commerce/flow-mails-the-customer.md, docs/memory/designer/typed-submission-fee.md
