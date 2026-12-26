---
name: decisions-made-product-349
description: Decisions made, product part 349 (2026-12-25, architect), rules only: an earlier refusal at an import, Create Order's contacts, the signed support link, a changed account in a channel
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-348.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Does a refusal hold after its contact is gone? (architect, 2026-12-25, #20386)
- Yes. An import of contacts asks the last answer a person or staff gave for the address before it opts anybody in; a yes an import wrote never lifts that no, and the import's switch never does.
- An erasure a person asked for counts as a refusal of that day for each of their addresses. SMS follows the same rule. Where the answers are kept: `decisions-made-product-350.md`.

## Which contacts do Create Order and the orders route offer? (architect, 2026-12-25)
- A person with the user role is offered only the contacts of their groups (`pg_contact_owner_sql()`); a contact out of reach "could not be found", for the API a 404.
- A sale to an account whose contact is out of reach shows the account's title only.

## What does the signed support link open? (architect, 2026-12-25)
- Its one conversation, whatever the account's proof of its address; it opens nothing else.

## How does a shared channel report a changed user account? (architect, 2026-12-25)
- Without a person's address: "E-mail: changed". The same for the phone number, the second step and the sign-in methods; the role stays named.
- Search, exports, notifications and webhooks read the same sentence.

Related: docs/memory/workflow/decisions-made-product-345.md, docs/memory/workflow/access-findings-off-github.md
