---
name: contact-of-address
description: pg_contact_of_address(): the contact an e-mail address belongs to, the oldest when several share it; who asks it, which queries of their own are left and why Mailchimp keeps the newest
module: contacts
---

## Which contact has this e-mail address?
- `pg_contact_of_address($address)` in `includes/fn/contacts.php`: the contact id, 0 for none. `contacts.email_address` is not unique; of several the oldest (lowest id) is taken. The address is trimmed; an empty one asks nothing, so a contact without an address is never the answer.
- It is a plain lookup: no right is asked and nothing is filtered. The caller checks what it must first (a mail's sender passed the check, a marketplace's relay address is left out, a form's own contact goes before the address).
- Before, seven places took the oldest, two the newest and the rest gave no order, so one customer's booking and mail could hang on two different contacts. The pick most callers made was kept.

- `pg_contact_of_recipient($address, $contact_id)`, same file: the contact a sender knows while it has the address, else the one above.

## Who asks it?
- A record that holds a name or an account asks for the person instead ([[contact-of-person]]): a booking's messages and surveys, the "New customer" step of a form.
- Bounce events for flows (`pg_event_workspace_payload()`), the booking's customer card, marketplace orders (`mp_order_contact()`), the values of a flow's e-mail box (`ws_flow_mail_contact()`), the contacts import check of `includes/import/write_contact.php`.
- An e-mail's preferences link that names no contact (`pg_email_link_contact()`, `core/unsubscribe-old-link.md`), a flow's marketing mail, a form's e-mail and a campaign's test for their preferences link, the person of an unsubscribe (`pg_email_unsubscribe()`).
- Changed from the newest to the oldest: a new mail conversation (`ws_mail_ingest()`). A conversation or channel already tied to another contact keeps it.

## Which queries of their own are left?
- Only ask whether a contact exists, so the pick does not matter: `import_contacts.php` (only unique contacts) and the offer eligibility in `custom_form.php`.
- On purpose another pick: `mailchimp.php` reads the contact changed last (`ORDER BY timestamp DESC`), so a later opt-out on the site wins over the order's box (`workflow/decisions-made-product-178.md`).
- Opt-in reads and writes go over every contact of the address, never over one (`core/opt-in-not-asked.md`).

Related: docs/memory/core/person-records-merge-census-links.md, docs/memory/workspace/workspace-crm-lead-intake.md
