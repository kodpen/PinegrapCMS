---
name: contact-call-number
description: Calling a contact from the panel: "Call this number" in the phone boxes of Edit Contact, linked numbers in the Contacts list, pg_phone_call_address() and what it dials
module: contact_list
---

## Where is a contact's number called?
- Edit Contact: a stored mobile, home or work phone carries "Call this number" in its box, as the e-mail box carries "Send Email". A fax and an empty box have none; the button dials the stored number, not what was typed since.
- Contacts list: the numbers are links (`pg_contact_list_phone_cell()`), also in a row's Details on a phone. Quick edit still edits the number.
- Before, a number was plain text everywhere in the panel and had to be typed again to be dialled.

## What does it dial?
- `pg_phone_call_address()` (`includes/fn/pasted_address.php`): `tel:` with the digits and a leading `+`, up to the first letter, comma, semicolon or slash, so an extension or a second number is not dialled into it. Fewer than three digits give no link.

Tests: `tests/contact_call_test.php`.

Related: docs/memory/ui/contact-shared-form.md, docs/memory/ui/list-search-phone-number.md
