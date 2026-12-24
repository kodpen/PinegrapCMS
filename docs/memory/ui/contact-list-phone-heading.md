---
name: contact-list-phone-heading
description: Contacts on a phone: the card's heading beside the picture (name, company, e-mail address, phone number, "No name") and the letters of the picture of a contact without a name
module: contact_list
---

## What does a contact's card say on a phone when the contact has no name?
- Its heading, beside the picture: the name `pg_contact_heading_name()` gives (full name, else company, else e-mail address), the phone number when that is empty too, "No name" last. Below 768 px only: the columns of a wide screen stay as they are.
- Symptom before: a contact with only an e-mail address or only a phone number was a "?" and nothing else, because the first four columns of the card (First Name, Last Name, Company, Business Phone) were empty and left out.

Related: docs/memory/ui/list-table-phone.md, docs/memory/ui/contact-list-names.md
