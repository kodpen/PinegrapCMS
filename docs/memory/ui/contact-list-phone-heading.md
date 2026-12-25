---
name: contact-list-phone-heading
description: Contacts on a phone: the card's heading beside the picture (name, company, e-mail address, phone number, "No name") and the letters of the picture of a contact without a name
module: contact_list
---

## What does a contact's card say on a phone when the contact has no name?
- Its heading, beside the picture: the name `pg_contact_heading_name()` gives (full name, else company, else e-mail address), the phone number when that is empty too, "No name" last. Below 768 px only: the columns of a wide screen stay as they are.
- Symptom before: a contact with only an e-mail address or only a phone number was a "?" and nothing else, because the first four columns of the card (First Name, Last Name, Company, Business Phone) were empty and left out.
- `pg_contact_list_card_name()` gives it (business, home, then mobile phone); the editor link's aria-label uses it too. `pg_contact_list_edit_link()` draws the heading as a `md:d-none` span in the picture's link.
- Hot Contacts has a Contact column of its own: the heading is drawn there only where that column is empty.

## Which letters does the picture show?
- Those of the name, else of the company, else of the e-mail address. A contact with only a phone number keeps "?": a digit is no initial.
- Test: `tests/contact_list_names_test.php`.

Related: docs/memory/ui/list-table-phone.md, docs/memory/ui/contact-list-names.md
