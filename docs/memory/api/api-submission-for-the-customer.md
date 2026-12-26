---
name: api-submission-for-the-customer
description: contact_id of POST /forms/{id}/submissions and of an assistant's new submission: the customer it is made for, as the box "For the customer"; refusals, scope, what follows, a merged contact
module: submission_customer
---

## What does contact_id do?
- It ties the new submission to that contact (`forms.contact_id`) and never makes one. The one writer: `pg_submitted_form_create()` with a customer, as Add a submission saves (`ui/submission-for-the-customer.md`). Without it nothing is different from before.
- Architect (2026-12-25): one rule for the doors. `pg_submission_customer_named()` asks `pg_submission_customer_contacts()`, which draws the box, so neither door ties what the panel would not offer. The record import and the Page Design Studio's new record take no customer.

## What is refused?
- "That customer could not be found.": a contact that is not there, one outside a User's contact groups, anybody without the contacts right. Asked first, so nothing else tells the three apart.
- Then: a form without an e-mail field that says whose it is (none, or two unconnected); that field not answered; another address in it. Letter case and blanks do not count.
- API: 422 on `contact_id`, a dry run too. A key without customers:read: 403 (`api_require_scope()`), as POST /files asks forms:read for `form_id`. 0, a text or a negative number is the router's 422; JSON null counts as not sent, as in every body field.
- An application that proposes a submission with a customer also needs customers:read (`ws_proposal_scopes()`), since its answer shows the card's words.

## What follows from it?
- What follows from the box: My Account of the proven address, not of who wrote it; the sender's copy; campaigns, flows and webhooks; no lead act. `form.submitted` goes out without the listeners then (`pg_submission_customer_announce_options()`), so the customer gets no satisfaction survey. The listeners also feed the Slack, Teams and Telegram targets and the Fediverse: as from the panel, they do not hear of it.
- `author_user_id` stays the writer (`forms.user_id`): both are kept, and My Account shows the record to neither the author nor the key's owner.
- `contact_id` of the FormSubmission answers it, as for any record. No name is given there.

## Can it be changed afterwards?
- By an assistant's proposal alone: `form` action `contact`, applied by a person (`workspace/workspace-change-form-reply.md`). Edit Submitted Form has no button for it, and the update route does not take it.

## What does the assistant's card show?
- "Form" with the form's name (`ws_ai_agenda_form_name()`; a bare number before). "For the customer" with the contact's tag, resolved for each reader (`ws_change_points_to()`); "A customer" for whoever may not open the contact. The channel's decision does not name it (`ws_change_decision_says()`).
- The rights are the person's who applies it, asked again then. A contact merged since the proposal: the one that stayed, which the card shows (`pg_contact_merged_into()`), if it has the address. A deleted one refuses the change. The API does not follow a merge.
- Not a contact proposed in the same answer ("new:a"): a field with one id takes none (`workspace/assistant-new-records.md`).

Tests: `tests/submission_customer_doors_test.php` runs the box, the API and the assistant through one list of expectations.

Related: docs/memory/api/api-form-submission-writes.md, docs/memory/api/api-form-rich-text-in.md, docs/memory/workspace/pinegrap-ai-agenda-writes.md
