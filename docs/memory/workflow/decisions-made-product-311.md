---
name: decisions-made-product-311
description: Decisions made, product part 311 (2026-12-23): a "Packing only" user reads the buyer's notes for the parcel on the Pack screen; an e-mail field's answer and a denied file link stay out
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-310.md`.

## Does a "Packing only" user read what the buyer wrote for the parcel? (architect, 2026-12-23, #18784, issue #18731)
- Yes. The Pack screen shows the shipping form's answers for that recipient (a gift note) and the answers of a product's form in their line, to everybody the screen opens for, a user with the "Packing only" right alone too.
- Why inside the owner's words: the right is "no prices and no customer e-mail" (owner, poll 193, `decisions-made-schema-41.md`). The note and the text to put on a product are what the person packing acts on, and that person already reads the name and address on the label of a pack they checked (`commerce/pick-pack-pack.md`).
- Limit 1: the right's line in the permission list says that the buyer's notes for the parcel are shown.
- Limit 2: the answer of a field whose type is e-mail is not drawn for a user with that right alone; a user with the orders right reads it.
  - Architect (2026-12-23): so is an answer that as a whole is an e-mail address, whatever its field's type, a deleted field's too. A note that names an address inside a sentence stays.
- Limit 3: no new door. A file the buyer uploaded is named; it is a link only where that user may already open it.
- The Site API's pack routes stay as they are: no name, address or answer on them (`api/api-pick-pack-routes.md`).
