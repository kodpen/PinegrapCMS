---
name: contact-number
description: A new contact never takes a number used before: pg_contact_insert() is the only INSERT INTO contacts, the kept value in config_text contact_number_highest, its lock, its first value
---

## Which number does a new contact get?
- One never used before: one above the higher of the kept value and `MAX(contacts.id)`, as accounts do (`core/user-number.md`).
- The kept value is the `config_text` row `contact_number_highest`.
