---
name: form-submitted-source
description: The form.submitted event says where the record came from (source) and, for a record an order made, the order and its line; which doors announce it, which stay quiet, what an order-made record gives
module: order_completion, submitted_form_writes, events
---

## Which doors announce a submitted form, and with which source?
- `site`: `custom_form.php`. `draft`: a record saved for later and finished, by its sender, by staff or by an assistant's change (`pg_submitted_form_completed_actions()`). `panel`: Add Submitted Form. `api`: POST /forms/{id}/submissions. `workspace`: the assistant's new record (`ai_agenda_kinds.php`). `order`: a product with Submit Form (`pg_order_complete_line_form_create()`), with `order_id`, `order_number` and `order_item_id`.
- `contact_id` is null where there is no contact; `panel`, `api` and `workspace` name the customer it was made for (`ui/submission-for-the-customer.md`, `api/api-submission-for-the-customer.md`). A new door adds its value to `ws_flow_form_sources()` and to the field's text in `webhook_payloads.php`; `tests/order_form_submitted_event_test.php` holds both.

## When does a panel door announce?
- Architect (2026-12-25): a door of the panel announces when it starts the form's "form submitted" campaign profiles. Where staff type in quietly, nothing starts and nothing is announced.
- Add Submitted Form: "Send notification e-mails" on, the record complete, the form enabled (`pg_submitted_form_typed_announce()`). A form with a fee is announced at once, as on the site; its e-mails and campaigns wait for the payment (`designer/typed-submission-fee.md`).
- The Page Design Studio's new record and Import Submitted Forms start no profile and stay quiet. The API and the assistant always announce, by themselves: `pg_submitted_form_create()` announces nothing, or they would be heard twice.
- The panel, and the API and the assistant for a named customer, announce without the listeners: the record's user is the member of staff, who would get the sender's satisfaction survey, and a customer who called was not on the site.

## What does a record an order makes give?
- One `form.submitted` for each record made (one per unit with "One Form per Quantity"), when the order completes. Before, only the profiles started, and a profile turned into a flow went silent for these records.
- Once: only the request that completes the order reaches its lines (`commerce/order-completion.md`), so a payment service's second message makes and announces nothing.
- A record the line only updates announces nothing: it was submitted before, and the profiles start nothing for it either.
- Survey: queued as for a site form, to the buyer's contact; one per person while it waits.
- Not given, as before: the form's fee (the product's price was paid; no `form.paid`), a support request and the form's WhatsApp message (their answer would be a second mail beside the form's own), an ad service's Lead (the order is its Purchase).

## How does a flow or a webhook leave them out?
- A flow: a Condition "Where the record came from" is not "Made by an order", on the canvas or in the quick setup's "Only when". An event kept before the field was there has an empty source and passes "is not".
- A webhook has no filter of its own: the receiver reads `source`.

## Can the profile and its flow both write?
- No: turning a profile into a flow switches it off, and around that second the flow starts only where the profile mailed nobody (`core/campaign-profile-flow-switch.md`); the record's contact is the campaign's.

## How does a start value offer a list?
- An output of `ws_flow_event_outputs()` may carry `values` (value => label): the canvas and the quick setup draw a select without "contains", GET /workspace/flow-choices gives them as `values` (empty for the others), and a run's sentence says the label (`ws_flow_condition_value_labels()`).

Related: docs/memory/api/api-announce-door.md, docs/memory/commerce/order-completion-lines.md, docs/memory/workspace/workspace-flows-condition-values.md
