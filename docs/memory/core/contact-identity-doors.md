---
name: contact-identity-doors
description: What each door that makes a contact asks for: the contact screens' one rule and who asks it (the API too), and what the imports, the counter sale and the site's forms ask
module: contact_identity
---

## What is the rule?
- One of first name, last name, nickname, company, e-mail address, business, home or mobile phone: `pg_contact_identity_fields()`, refused with `pg_contact_identity_message()` ("Enter a name, a company, an e-mail address or a phone number.").

## Which doors ask it?
- Create and Edit Contact, the contact list's quick edit, and since #19125 a contact made in the Workspace: the drawer, `/create contact`, a proposal of Pinegrap AI or of an application (`ws_change_contact_required()`, the same fields by their Workspace names). Before, the Workspace refused a phone number alone.
- A change card that would empty the last of them, one contact or many, since #22013 (`workspace/change-card-required-fields.md`).
- `POST /customers` and its MCP tool, since #20216: `pg_contact_identified()` on what is sent (first name, last name, company, e-mail, phone). Before, a phone number alone was refused.

## Is a contact with the same phone looked for?
- No, through no door: a number is shared more often than an address, so the same number twice is two contacts, as with the same address. Architect (2026-12-24): the API finds one exactly as the drawer does, no wider.
- The number is kept as typed, a run of blanks read as one space (`pg_contact_phone_text()`, the Workspace's reading of a text field).

## What do the others ask?
- Import Contacts: any cell that names something, switches and dates aside (`pg_contact_import_row_empty()`). An import from another system: name, e-mail address or mobile phone (`pg_import_precheck_contact()`); a company alone is skipped.
- Counter sale makes no contact, it picks one. Checkout, booking, a form, sign-up and marketplaces write what their own fields require.

## How is a contact with only a phone number called in the Workspace?
- By the number (`ws_contact_ref_text()`), for who may open the contact; before, its tag said "Contact" and the drawer named nobody after Create.

Tests: `tests/api_customer_phone_only_test.php`, `tests/workspace_command_create_contact_test.php`, `tests/workspace_record_tags_test.php`.

Related: docs/memory/ui/contact-form-refused-save.md, docs/memory/workspace/workspace-create-contact-row.md
