---
name: workspace-change-form-complete-flows
description: What the card that completes a submission says of a live automation flow's e-mail to its sender, sure or only possible; the chain's mark, the Site keeper, a fee owed (#24126)
module: submitted_form_list_edit, order_ship_mark
---

## What does the card say of a flow that e-mails the sender?
- A flow on "A form is submitted" that mails at every run: "An automation flow e-mails the visitor.", beside the lines for the form's own e-mail and its campaigns, each said once.
- One that only may (a Condition, a Wait, sending hours, marketing, an address read from the run): "An automation flow may e-mail the visitor.", without "Completing it writes to people." when nothing else goes out.
- Nothing for a flow of another form, a paused one, one that mails staff alone, with flows switched off, or for a record whose sender has no address. An SMS or WhatsApp box is not named.

## Which flows are this form's?
- `pg_submitted_form_flow_graph()` (pure) keeps a graph whose start names the form or no form, and takes the form off the start: with it a flow never counts as sure (`pg_event_flow_box_sure()`). `pg_event_flow_mails()` reads the flows and takes it as its last argument.
- `pg_submitted_form_completing_sends()` gives the answer as `flow`: `sure`, `maybe` or ''.

## And while a fee is owed?
- It is said then too: `form.submitted` is announced when the record is completed, the fee owed or not, while the form's own e-mails and campaigns wait for the payment (`designer/fee-form-campaign-at-payment.md`).
- A flow on the order completing writes for the fee is named in the same words: `workspace-change-form-complete-fee-flow.md`.

## Who else reads it?
- A chain's step is marked "E-mails the customer" for a sure flow alone.
- The Site keeper after reading the web: a flow that mails or may mail the sender makes the record wait for a person, as a campaign does (`site-keeper-after-web.md`).
- The panel's own screens (Convert Complete, the list's Status) say nothing of what is sent.

## Tried?
- On a sandbox, the card beside the mails that went (confirmed 1, 2027-01-01): a flow for the form and for every form, another form's, a paused one, staff alone, a Condition either way, a profile turned into a flow at once and after two days, a profile and the form's e-mails beside a flow, a fee owed.

## Why?
- The campaign profiles alone were counted: once such a profile became a flow, the card no longer said that the sender is written to.

Tests: `tests/workspace_change_form_complete_test.php`.

Related: docs/memory/workspace/workspace-change-form-complete.md, docs/memory/commerce/flow-mails-the-customer.md
