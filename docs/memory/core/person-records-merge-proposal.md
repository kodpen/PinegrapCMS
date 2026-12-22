---
name: person-records-merge-proposal
description: MC5 proposal (2026-12-22): what contact, user, ERP account and guest screens build twice, one Connected records card, sizes, whose right each row asks, what the owner decides
module: contacts
---

A proposal for the architect, not a decision.

## What is the same and built more than once?
- The ledger line (link, balance, who owes whom, "Open an Account"): `edit_contact.php` and `edit_user.php`, a near copy; only the first hides "Open an Account" from a read-only accountant (no loss: Edit User is staff only).
- The tied contact as a card: `edit_user.php` (`pg-contact-card`) and `erp_account_form_contact_summary()`, two looks. The tied user: a line on Edit Contact, a line in the ERP card.
- Reading the ties: `pg_person_records()` ([[person-records-read]]; the Workspace uses it), `erp_contact_summary()`, own queries in `edit_contact.php` and `edit_user.php`.
- A contact's name: `pg_contact_heading_name()` (`includes/fn/contacts.php`), `ws_contact_ref_text()` and `ws_flow_contact_name()` with the same order (name, company, e-mail); `erp_contact_summary()` ends in "#id" instead of the e-mail, `pg_explorer_contact_name()` starts with the nickname. Reason: not found.
- The photo: `pg_contact_form_photo_facts()` reads `file_id`, then `image`; the ERP card and Edit User differ, a fault (issue #17662).
- The user-open rule is `pg_can_open_user()`, written again by hand in `edit_contact.php` and `ws_person_edit_url()` (`includes/workspace/people.php`).

## What differs for a reason?
- Four tables. `erp_account_for_contact()` says it: a supplier has no contact record, and a contact who never bought needs no ledger. `ws_ref_types()`: address book, login and current account are three things.
- The account's own title, tax number and address: documents are issued with them.
- `pg_contact_display_name()` (public pages) never shows a username; its comment says why.
- The team person card: about work, not a customer.
- A guest has only a name: the link is the way in, no account is made.

## What is proposed?
1. One read, `pg_person_records($type, $id, $viewer)`: contact, users, accounts and what the viewer may see of each, from any of the three and with more than one tie. Built: [[person-records-read]].
2. One card "Connected records" on Edit Contact, Edit User, Edit Account and the ERP drawer. Look: Edit User's `pg-contact-card`, the one with photo, name and actions together; the ERP card's search and Unlink stay beside it. Two steps (contact and user; ERP).
3. One "contact of this e-mail address" function with one pick rule. One step; it changes which record is found.
4. One contact name: `pg_contact_heading_name()` wins, being used by most lists. Small.
5. One photo read, with the issue above. Small.
- Not proposed: one table, copying fields between the records, a card for a guest while nothing ties it.

## Whose right does each row ask?
- Contact: `pg_can_open_contact()`. User: `pg_can_open_user()` for the link; the username is shown today on Edit Contact and the ERP card without it.
- Account and balance: the ERP right; "Open an Account" also not read-only.
- Guest: reading the room; a card outside the Workspace would have to ask the room, not the role.
- A row the viewer may not see is named by its kind, as the Workspace does.

## What needs the owner's word?
- Which right do a linked contact's details and the contact search ask in ERP: the ERP right, as today, or the contacts right too?
- Which contact wins when several share an address: the newest or the oldest?
- Does an e-mail changed on Edit User or Edit Contact change the other, or offer to?
- May a guest be tied to a contact? It needs a column on `ws_guests` (schema), and brings the guest into merge, erasure and export.

Related: docs/memory/core/person-records-merge-census.md, docs/memory/core/person-records-merge-census-links.md, docs/memory/ui/erp-link-rights.md
