---
name: decisions-made-product-394
description: Decisions made, product part 394 (2026-12-26, owner polls 554 and 555): private notes and Data tables of a deleted account, WhatsApp and SMS conversations at an erasure, the Workspace's own rows
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-393.md`.

## What becomes of a deleted account's private notes and Data tables? (owner, 2026-12-26, agent channel poll 554, message 9133)
- Asked because both stood in the database for nobody after an account's deletion. The owner chose "Notlar silinsin, tabloları yönetici devralsın". Not chosen: both deleted for good, which the architect had recommended.
- Private notes are deleted with the account and with an erasure. An erasure deletes the private tables too.
- At an account's deletion each Data table of the account that belongs to no channel (private, shared or shown on the site: `decisions-made-product-399.md`) is listed by name, rows and last change, and the person who deletes says "Hand over" or "Delete" for each; the new owner is an active team member, Manager and above. The deletion waits for every answer.
- Architect: a table handed over arrives private to its new owner; the API and the bulk deletion take the answer as a parameter and refuse without it; a person deleting their own account deletes or shares first; a private table says in one help line that a manager can take it over. Leaving the team or a disabled account changes nothing.

## Does an erasure touch a WhatsApp or SMS conversation? (owner, 2026-12-26, agent channel poll 555, message 9134)
- Two earlier words met: e-mail conversations are not touched (poll 3360, `decisions-made-workspace-28.md`), and `whatsapp_inbox` goes with the contact's erasure (`decisions-made-schema-17.md`), while the same message stands in both places.
- The owner chose "E-posta gibi: konuşma kalsın": the conversation stays in the team's channel with its number, name and text; the raw `whatsapp_inbox` row goes. One rule for e-mail, WhatsApp and SMS. Not chosen: the customer's messages leave the conversation too.
- "Two years" for a received message is the suggested default of an opt-in retention rule of the Privacy centre, never a job that deletes by itself.

## What else of the Workspace goes with a person? (architect, 2026-12-26)
- Rows that are the account's own alone go with its deletion and so with an erasure (`core/privacy-erasure-as-deletion.md`): inbox lines, read marks, reminders, hidden messages, memory choices, own templates, department lines, shares given to them, holiday feeds, the profile.
- A customer channel's name the software made from the contact's name is replaced; a name staff typed is listed under "Where the name may still stand".
- A guest session's row is deleted 30 days after the session ended, and at once for the rooms of an erased contact.
- The export lists the person's conversations of every mailbox; where its maker cannot open the mailbox, without subject and text.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/workspace/gone-person-flows.md
