---
name: contact-identity-doors
description: What each door that makes a contact asks for: the contact screens' one rule and who asks it, and what the API, the imports, the counter sale and the site's forms ask
module: contact_identity
---

## What is the rule?
- One of first name, last name, nickname, company, e-mail address, business, home or mobile phone: `pg_contact_identity_fields()`, refused with `pg_contact_identity_message()` ("Enter a name, a company, an e-mail address or a phone number.").

## Which doors ask it?
- Create and Edit Contact, the contact list's quick edit, and since #19125 a contact made in the Workspace: the drawer, `/create contact`, a proposal of Pinegrap AI or of an application (`ws_change_contact_required()`, the same fields by their Workspace names). Before, the Workspace refused a phone number alone.

## What do the others ask?
- `POST /customers` (and its MCP tool): first name, last name, company or e-mail; a phone number alone is refused.
- Import Contacts: any cell that names something, switches and dates aside (`pg_contact_import_row_empty()`). An import from another system: name, e-mail address or mobile phone (`pg_import_precheck_contact()`); a company alone is skipped.
- Counter sale makes no contact, it picks one. Checkout, booking, a form, sign-up and marketplaces write what their own fields require.

## How is a contact with only a phone number called in the Workspace?
- By the number (`ws_contact_ref_text()`), for who may open the contact; before, its tag said "Contact" and the drawer named nobody after Create.

Tests: `tests/workspace_command_create_contact_test.php`, `tests/workspace_record_tags_test.php`.

Related: docs/memory/ui/contact-form-refused-save.md, docs/memory/workspace/workspace-create-contact-row.md
