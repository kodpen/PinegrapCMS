---
name: record-address-change-sender
description: When a form record's e-mail address is changed, staff say whether the account that sent it keeps seeing it; the panel, the API, a bulk edit and an import
module: submitted_form_writes, forms
---

## What happens when staff change the e-mail address of a form record?
- When a record's e-mail address is changed, staff say whether the account that sent it keeps seeing it.
- The address is the connect-to-contact e-mail field (`form_fields.contact_field = 'email_address'`); the account is `forms.user_id`.
