---
name: contact-merge-hunt
description: Bug hunt of Merge Contacts / Merge Selected (#18458): what was lost or mixed when two contacts became one, what read clean, what is left (a second member ID, phone or address)
module: contacts
---

## What did the hunt of the contact merge fix?
- A mailing list a person had left came back: an opt-out was read only through a group membership.
- An SMS refusal of the merged contact no longer stopped marketing SMS; one given at the checkout was lost longer (#23504).
- A lifetime member got the other contact's old end date and lost the member pages.
- Two addresses, two tax numbers or two affiliate codes were mixed column by column; a waiting affiliate code was approved.
- An IYS refusal lost to an approval, and the answer about another mobile number was taken.
- A merge that stopped half way left the kept contact in no group; two merges at once could move records to a deleted contact.
- The rules now: `core/contact-merge-columns.md`.

## What read clean?
- Every table with a contact id is a holder (`core/contact-holders.md`): orders, forms, quotes, bookings, volunteers, Workspace flows, tasks and table cells. None has a unique key the move breaks.
- A scheduled Workspace action keeps a contact group in its settings, never a contact.
- Reward points, store credit, gift cards and referral codes go by the user account, whose contact always stays; two contacts with an account each are both left.
- The merge gives the account nothing for the sales that moved, and their cancel takes nothing of it back (#24044): `commerce/order-cancel-merged-contact.md`.
- More than one ERP account, or a second affiliate code that earns, in a group: not merged, with a notice (`core/contact-merge-refused.md`). Three contacts merge as two do.

## What is left?
- The member ID of the shorter membership goes: a member without an account can no longer activate one with that number, only with the one that stays. The question of the merge names both (`contact-merge-member-id.md`).
- A second phone or address the kept contact has its own of stays only in the Audit Trail's delete line. A booking made with such an address is found through that line: `merged-contact-bookings.md`. Notes are all kept: `contact-merge-note.md`.

Related: docs/memory/core/contact-merge-columns.md, docs/memory/core/contact-holders.md, docs/memory/core/contact-merge-refused.md
