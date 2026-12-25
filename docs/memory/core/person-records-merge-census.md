---
name: person-records-merge-census
description: MC5 census (2026-12-22), part 1: one person as contact, user, ERP account and Workspace guest: each side's screens, cards and drawers, what each shows of the others, who may see it
module: contacts
---

Read in the code, nothing opened on a sandbox. The links: `person-records-merge-census-links.md`. Same, different and the proposal: `person-records-merge-proposal.md`.

## Where is a contact shown?
- Edit Contact (`edit_contact.php`), from Contacts. Right: `pg_can_open_contact()` (`includes/fn/auth.php`): staff (roles 0 to 2), role 3 with the contacts right and the contact in one of their groups.
- Of the others: card "Connected records" (`ui/connected-records-card.md`): the username, or "Create a user for this contact" for staff; "Ledger account" with the balance and who owes whom, or "Open an Account" (not for a read-only accountant). No guest.

## Where is a user shown?
- Edit User (`edit_user.php`), from Users. Right: `pg_can_open_user()`: an administrator any, designer and manager only a lower role, role 3 none.
- Of the others: the same card (`pg-contact-card`: photo, name, the contact's e-mail, member ID, "Open contact"), "Ledger account" with the balance or "Open an Account", "Create Contact" when there is none. No guest.

## Where is an ERP account shown?
- Edit Account (`edit_erp_account.php`), Accounts (`erp_accounts.php`, Contact column a mark) and the drawer (`erp_drawer_account()`, `includes/erp/drawer.php`: balance, type, tax, e-mail, phone, address, connected records, movements, invoices). Right: `validate_erp_access()`.
- Of the others: the same card (`erp_connected_records()`), form and drawer: the contact, its users, its other accounts; search and Unlink on the form. The user is seen only through the contact. No guest.
- Its links ask the target's right (`ui/erp-link-rights.md`); a linked contact asks the ERP right, the search and a contact not linked yet are names only for who may not open the contact (`ui/erp-contact-search-rights.md`).

## Where are they shown in the Workspace?
- Customer card on a channel's Summary (`ws_customer_card()`, `includes/workspace/customer.php`), for a contact, user or account. Each section asks its own right (`ws_customer_summary_rights()`): orders the commerce right, balance the ERP right, forms theirs. A tie the reader may not see is named by its kind only.
- Tags and their drawer (`ws_refs_resolve()`, `refs.php`; `openRecord()`, `workspace.js`): `contact`, `user_account`, `erp_account`; quick edit for contact and account, not for a user.
- Team person card (`ws_person_card()`, `person_card.php`): role, title, departments, working day, away days. It is about a team member at work, not a customer; no contact, account or order on it.

## Where is a Workspace guest shown?
- Entered with "Talk with a guest" on the new channel form (`ws_guest_start()`, `includes/workspace/guests.php`; staff only, `ws_can_host_guests()`): a typed name, nothing else.
- Shown as a line under Guests in Channel info (`ws_channel_info_guests()`): name, letters, read or write, who shared and when. Every reader of the channel sees it; last seen only its manager. No card, no drawer, no tag (`person-card-facts.md`).
- Of the others: nothing. The room's own customer field can name a contact, user or account (`ws_channel_update()` and the channel form do not ask the kind), which says what the room is about, not who the guest is.
- An approver outside the team (`ws_approval_guests`) is a fifth, separate record: typed name and e-mail per approval.

## What of empty, gone and failed states?
- Edit User and Edit Contact offer to make the missing record; the ERP card says "No contact is linked to this account."; the Workspace card is removed when the customer is gone.
- A deleted contact stays in `erp_accounts.contact_id` and is read as none (`erp/erp-account-contact-link.md`).

Related: docs/memory/core/person-records-merge-census-links.md, docs/memory/core/person-records-merge-proposal.md, docs/memory/plans/merge-candidates-census.md
