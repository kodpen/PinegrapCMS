---
name: contact-merge-refused
description: Which groups of duplicate contacts a merge leaves (two ERP accounts, two affiliate codes that earn, different first names, a shared phone), why, and the one notice of both merge screens
module: contacts
---

## Which groups are not merged?
- `pg_contact_merge_refused()` (`includes/fn/contacts.php`) answers the reasons for the whole group; `merge_contacts()` leaves the group as it is and counts it by reason in `$refused`.
- `erp`: more than one contact has an ERP account (`pg_contact_merge_conflicts()`).
- `note`: the notes together do not fit their column (`contact-merge-note.md`).
- `names`: Merge alone, not Merge Selected: the contacts of the address have different first names (`merge_contacts()` asks it, [[contact-merge-different-names]]).
- `phone`: Merge Selected alone: contacts that share a phone number, past what one merge takes or with two user accounts ([[contact-duplicates-by-phone]]).
- `affiliate`: a code would go that earned or still earns (`pg_contact_merge_affiliate_code_lost()`, pure).

## When is an affiliate code one that earns?
- Two different approved codes: always, with no commission, recurring commission profile or visit yet too. The affiliate may have given the link out, and `pg_order_affiliate_rate()` finds an affiliate only by a code a contact holds.
- A code that is not approved: when a commission or a recurring commission profile names it and the group has another code.
- A waiting code without either earned nothing, so it gives way; one code in the group goes to the contact that stays; the same code twice is one code. The affiliate program being off changes nothing.

## Why not merge and move the commissions?
- `commissions.affiliate_code` is the affiliate's only name on a commission, and a contact has one code. Rewriting the commissions would still end every link given out with the other code.
- Symptom (#18462): the second code's commissions stood without a person and its links earned nobody a commission.

## Where can a merge start, and what is said?
- Only on two screens: Merge Contacts (All Duplicate Contacts, `view_contacts.php`) and Merge Selected (`edit_contacts.php`). The contact's own screen, the Site API, the Workspace and Pinegrap AI have no merge.
- Both write `pg_contact_merge_notice()`: how many were merged, then one sentence a reason. When nothing was merged because groups were left, the reasons stand alone, without the sentence about user accounts.

## Tests?
- `tests/contact_merge_fill_test.php`.

Related: docs/memory/core/contact-merge-columns.md, docs/memory/core/contact-merge-hunt.md, docs/memory/core/contact-holders.md
