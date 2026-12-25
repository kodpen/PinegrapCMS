---
name: member-moves-shared-address
description: Which contacts take the new address when a signed-in member changes it on Email Preferences while a family shares the old one: their own, not the relatives'; a member without a name; waiting campaigns
module: contact_of_person, email_address_moved, email_preference_lists
---

## Whose address changes when a member of a family changes it on Email Preferences?
- The member's own contact and those not told apart from it by first name (`pg_contacts_going_along()`, [[contact-of-person]]). The relatives keep address, opt-in, lists and the "Last Modified" of their contact; before, every contact of the address moved.
- The member's own contact is always among them, also when its stored address was another one than the account's.
- The answers of the same save (campaign e-mails, lists) belong to those who move. A save that leaves the address as it is answers for every contact of the address, as before: an opt-out belongs to the address. Another letter case is no change.

## What if the member's contact has no first name?
- It is told apart from nobody. When the others of the address are several people (two of them told apart), only the contacts without a name go with it; when they are one person, all go, as before. An account holds no name of its own to ask, only its contact does.
- Left: with one other person on the address, that one's contacts still go along with a nameless member. The same rule holds for the confirmation link (`pg_eap_confirm()`).

## What about a list the page shows ticked because a relative is on it?
- The page shows the address's lists, so the member may leave a relative's list ticked while taking a new address (`pg_email_lists_left_behind()`). An open list is joined by those who move, as the page and the consent log say; a closed one is not joined and writes no consent row.

## Which waiting e-mail goes along?
- `pg_email_move_waiting_mail()` moves a campaign's recipient row when the contact it names has moved. A campaign has one row per address, naming one contact: when that one leaves, somebody of its groups still at the old address (opted in, unless transactional) gets a row there. Before, the relatives lost the campaign.
- Not the other way: when the row names a relative who stays, the member gets no row at the new address for that campaign.
- Rows without a contact stay at the old address: an address typed into Create Campaign, a gift card's recipient, a guest's back-in-stock notice, the mail queue. Coming bookings and a member's waiting back-in-stock notices go by account (`pg_email_move_bookings()`), one the member made for a relative too.

## Does contacts.user tie a contact to the account?
- No: it is who changed the contact last (Contacts list, Approve Affiliate). The account's contact is `user.user_contact`. A save without a new address still writes it to every contact it answers for.

## Do the other doors move only one contact?
- Yes, by id: Edit Contact, the Contacts list, checkout (three pages), the affiliate sign-up, Import Contacts, the API's customers, the Workspace. An account's address changed by staff changes no contact.

Test: `tests/member_moves_shared_address_test.php`.

Related: docs/memory/core/contact-of-person.md, docs/memory/core/email-address-moved.md, docs/memory/core/family-shares-address-hunt.md
