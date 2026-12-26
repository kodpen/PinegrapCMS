---
name: submission-for-the-customer
description: The "For the customer" box of Add a submission: staff confirm the contact a typed submission belongs to; what is tied, what is made, who reads it, what stays with the member of staff
module: submission_customer
---

## Whose is a submission staff type in for somebody else?
- Architect (2026-12-25): staff say so in the box "For the customer" (`pg_submission_customer_card()`), proposed from the typed e-mail address. Only their choice ties the submission (`forms.contact_id`) or makes a contact; nothing is tied silently. "No customer" is chosen until then: saved as before, no contact made or changed.
- `forms.user_id` stays the member of staff who typed it. The two columns together say "typed in for": `pg_submission_typed_sql()` (staff account, a contact that is not its own, no visitor address). No column, no mark.

## What does the box offer?
- The address of the field connected to the contact's e-mail, else of the form's only e-mail field; none, or two unconnected: no box. A site form's e-mails ask in that order.
- Every contact of the address the person may open, and "A new contact". Without the contacts right: no box, and the lookup answers nothing. A contact outside a User's groups is left out without a word.
- The choices follow the typed address (`customer_choices` post of the screen itself, no address in a log). Another address puts the choice back to "No customer"; the server refuses a choice made for another address, and "A new contact" when a contact has appeared since.
- Back brings the choices back from the history entry, so the same form is recognised (`form_saved_once.php`): one submission, one contact.
- Without scripts: "Show me the contacts of the address when I save", and the save comes back with them.
- Contacts have no Recycle Bin: a deleted one is no longer offered.

## What does a new contact take?
- `pg_form_contact_part()` makes it (the site form's own door, `by_staff`) from the connected answers. Never a marketing answer: it starts as not asked, or refused where the address refused. The Audit Trail names the member of staff.
- Groups: the form's own, unless it is a mailing list or asks for a confirmation; for a User one of their own groups, picked when there are several. No membership, no account.
- A contact that was there keeps its values, groups and consent. Either way a volunteer programme's form becomes that contact's application.

## Who reads it, and where do the mails go?
- My Account's list (`pg_submission_customer_account_where()`): the account whose proven address is the contact's and is still the record's own connected answer. An account not proven sees nothing. The member of staff no longer finds it among their own there.
- The sender's copy goes to the customer in their language (`pg_outside_mail_lang()`), an unconnected e-mail field included (`pg_submission_customer_address()`), an application's decision too. The form's campaigns, flows and webhooks get the contact.
- It is no lead act of the person (`visitors/lead-earlier-act-own.md`).
- The fee order names no contact: My Account lists orders by the contact, without asking for the proof.

## What was left?
- The API and an assistant's proposal name a customer under the same rule: `api/api-submission-for-the-customer.md`. The record import and the Page Design Studio write no contact, as before.
- With the e-mail field not connected the record is tied, but My Account does not list it: every reader of a record by address asks the connected field.

Tests: `tests/submission_customer_test.php`.

Related: docs/memory/core/submitter-email-access.md, docs/memory/designer/staff-answer-site-name.md, docs/memory/designer/typed-submission-fee.md, docs/memory/core/account-speaks-for-proven-address.md
