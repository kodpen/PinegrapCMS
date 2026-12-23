---
name: decisions-made-product-280
description: Decisions made, product part 280 (2026-12-22): what an ERP clerk without the contacts right sees of a contact: the linked one in full, the linking search and an unlinked one by name and company only
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-279.md`.

## What does an ERP clerk without the contacts right see of a contact? (owner, 2026-12-22, agent channel poll, message 5198)
- Before: the ERP right alone showed the name, e-mail address and phone of the contact linked to an account, and let the clerk search every contact while linking one (`core/person-records-merge-census.md`).
- Asked with three choices: the linked contact stays, the search shows the name only; as today; the contacts right is needed for all of it. Owner: "Bağlı kişi görünsün, arama yalnız ad göstersin".
- Decided: the contact linked to an account the clerk may open stays in full, it is the account's own person. The search that links a contact answers name and company only, and matches on name and company only, so a typed e-mail address or phone number confirms nobody. With the contacts right everything is as today.
- The read-only accountant gets no search: it cannot link.

## How did the architect settle the rest? (architect, 2026-12-22)
- A contact not yet linked is shown to that clerk by name and company only on every ERP screen, the card and a form filled from a contact included. What the clerk typed into a form stays; what would be read from the contact is not shown.
- Linking stays allowed, and the linked contact is then seen in full: opening accounts is the clerk's work and the owner chose "the linked contact stays". Linking and unlinking write a line to the ERP audit trail with the contact's number.
- A new account saved with a contact gets every empty field the form used to fill from the contact filled by the server, so "an account from a contact" gives what it gave. Editing fills nothing.
- Corrected 2026-12-23: the first wording named e-mail, phone and address only, and #18370 left the tax number empty for that clerk. Filling it shows the clerk nothing new: the linked contact is seen in full after the save. The worker takes the list of fields from the form as it was before #18370.
- One function decides, asked by every ERP place that searches, lists or reads a contact. No link `ui/erp-link-rights.md` gates changes.
- The search answers no picture, with or without the right.

Related: docs/memory/ui/erp-link-rights.md, docs/memory/plans/features-merged-2.md
