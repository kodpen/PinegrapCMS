---
name: one-pays-another-comes-hunt
description: Bug hunt of one person who books and pays while another one comes (#22902): booking, ticket, order, invoice, form, file; whose name, mail and data each thing takes
---

## Which story is walked?
- A daughter pays her mother's care, a parent has three children in different courses, an assistant books for the director, a firm pays its people's trainings. The seams are the payer, the signed-in account, the contact on the record, the guest named on the form and the invoice's recipient.

## What was fixed?
- Erasing the account of the one who booked cancelled and emptied the other person's booking. It now stays and loses the account; the rule is in `commerce/booking-retention.md`.
- A WhatsApp message from a number two contacts share went to the newest of them. It goes to the one the profile name fits (`platform/whatsapp-webhook-events.md`).

## What was read and is right?
- Booking: messages, reminder and guest language take the person by name and address (`booking_messages.php`, `booking_link_again.php`); a contact's bookings and the agenda link tell two people with one phone apart (`booking_phone_person.php`, `pg_booking_agenda_contact_id()`); a signed-in payer's deposit order is the payer's.
- Ticket: the guest's name stands on it, in the check-in list, its search and CSV; its mail goes to the buyer.
- Order and invoice: the contact at checkout, the refund mail (the order's address and language), the ERP account of an order, My Invoices (the member's own account only).
- Form: one sent by a signed-in person for somebody else gets a contact of its own, and the erasure and the export leave it out (`privacy_own_forms.php`).
- Files: who opens an attachment and a form record's file (`file_open.php`).
- Merge, a moved e-mail address, surveys and flows ask `pg_contact_of_person()` (`contact-of-person.md`).

## What is so on purpose or was left?
- A booking in the other's name but with the payer's own address, or without one, still goes with the payer's erasure; so does one where the person has no contact with a name: nothing tells the two apart. Where the other one is a contact of that address, staff tick who is meant and the name decides (#23053).
- The retention pass counts a booking made for another as the payer's activity (`privacy_retention.php`).
- An order an assistant places from the account is the account's when it is erased, whoever it was for.
- A course certificate carries the account's own contact name: one account is one learner.
- Only read, not run: the event waiting list and the invoice's public link. Not walked again: signed contracts, credit notes and a form sent twice (`practice-two-months-hunt.md`), repeating invoices (#22850), the reports' counts, which go by address.

Related: docs/memory/core/family-shares-address-hunt.md, docs/memory/commerce/gift-for-another-hunt.md
