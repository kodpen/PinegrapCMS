---
name: contact-call-number
description: Calling a customer from the panel: "Call this number" on Edit Contact and a booking, linked numbers in lists, on orders, returns, ERP accounts, volunteers; what pg_phone_call_address() dials
module: contact_list
---

## Where is a contact's number called?
- Edit Contact: a stored mobile, home or work phone carries "Call this number" in its box, as the e-mail box carries "Send Email". A fax and an empty box have none; the button dials the stored number, not what was typed since.
- Contacts list: the numbers are links (`pg_contact_list_phone_cell()`), also in a row's Details on a phone. Quick edit still edits the number.
- View Order: the Phone row of the Customer card and the line under each shipping address; Record a return: the number under the e-mail address (`pg_phone_call_link()`, #19014).
- A booking's screen: "Call this number" in the phone box, as on Edit Contact; a new booking has none.
- A return's own screen (`view_return.php`): the number under the e-mail address.
- Bookings, list view: the number in the Contact column.
- ERP accounts: Phone in an account's side panel (`includes/erp/drawer.php`).
- A volunteer programme: Phone in a volunteer's side panel.
- Left as text: the contact picked on an ERP account's form (a choice in progress) and the supplier printed on an incoming e-document.
- Text without a number ("ask at the desk") stays text. Printed pages and the site's own order pages show plain text.
- Before, a number was plain text everywhere in the panel and had to be typed again to be dialled.

## What does it dial?
- `pg_phone_call_address()` (`includes/fn/pasted_address.php`): `tel:` with the digits and a leading `+`, up to the first letter, comma, semicolon or slash, so an extension or a second number is not dialled into it.
- A zero in brackets after a country code ("+49 (0)171 …", "+90 (0532) …") is left out: with it the call went to a number that does not exist; Italy and a few others keep theirs.
- Fewer than three digits give no link. A screen that shows a number to read uses `pg_phone_call_link()`, which gives the link or the text, escaped.

Tests: `tests/contact_call_test.php`.

Related: docs/memory/ui/contact-shared-form.md, docs/memory/ui/list-search-phone-number.md
