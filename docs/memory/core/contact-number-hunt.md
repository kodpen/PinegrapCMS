---
name: contact-number-hunt
description: Bug hunt of a contact's number or address that changes hands (2026-12-31, #23892): deleted and merged contacts, consent, visitor journey, Lead sources; what was fixed, what read clean, what was left
module: contact_number_since
---

## What was the area?
- A record tied to a contact number, a phone number or an e-mail address after the contact was deleted, merged or given another number: contact screens, journey, consent records, Personal data export and erasure.

## What did it fix? (#23892)
- Consent: a new holder's yes was not recorded while an earlier holder's yes stood under the number, so no marketing SMS went. `pg_consent_log_rows()` leaves out a yes from before the day; a no stays, and so does what the address or the account finds.
- Visitor journey: how long a browser is its contact's, and that a visit counts from the day of its tie: `visitors/lead-browser-holder.md`.
- Merge: a channel tied to the merged contact by hand stayed under the merged number, though every screen had shown it as that contact's. `pg_contact_merge_left_tied()` goes by the day of the tie, for browsers and visits too.
- Lead sources: a contact counts once as a lead, so a new holder's lead was not counted after an earlier holder's, and the earlier one's read as converted by the new one's purchase. Each holder counts by themselves (`pg_lead_sources_read()`).
- Delete: an earlier holder's order without an invoice refused the deletion of today's holder (`pg_contact_orders_to_invoice()`).

## What read clean?
- Two contacts of one address merged in either direction, the one that stays deleted later: the search by the address finds every record of both once.
- One number written as 0532…, 532…, +90 532… and with spaces or dashes: one number for WhatsApp, All Duplicate Contacts and SMS consent.
- The doors that delete a contact (contact screen, list, API, Workspace, submitted forms, an import taken back) write the delete line.
- Speed: view_contacts.php with 3,000 contacts asks a fixed number of queries, 123 to 175 a view, with none or 200 numbers given again. (confirmed 1, 2026-12-31)

## What was left?
- Deleting submitted forms with their contacts keeps a contact while an earlier holder's submission or yes stands under its number: the safe side.
- Import Contacts was read, not run again (`import-contacts-hunt.md`).

Tests: `tests/contact_number_hunt_test.php`, `tests/lead_browser_holder_test.php`.

Related: docs/memory/core/contact-number-since.md, docs/memory/core/contact-merge-earlier-holder.md, docs/memory/core/deleted-contact-old-number.md, docs/memory/visitors/lead-browser-holder.md
