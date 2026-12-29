---
name: decisions-made-schema-80
description: Decisions made, schema part 80 (2026-12-22): Address 1 and Address 2 of orders, ship_tos, address_book and contacts become varchar(255); names and company stay 50
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-79.md`.

## How long may an address line be? (owner, 2026-12-22, agent channel poll, message 5332, and message 5335, #17946)
- Before: Address 1 and Address 2 were varchar(50) in `orders`, `ship_tos`, `address_book` and `contacts`, ten columns. A Turkish street address is often longer (the example had 72 characters); a longer line was refused and the customer split it over the two boxes.
- Asked with three choices: 100 characters, 255 as an ERP account's address, or 50 as today. The owner chose 100 in the poll and then wrote: "255 olsun, global ölçekte daha fazla gerekebilir". The second answer is the decision.
- Decided: the ten columns become varchar(255). First name, last name and company stay 50; `contacts.company` became 255 later (`decisions-made-schema-142.md`).
- Shape: one migration step of the open version, one ALTER a table so each table is rebuilt once; character set, collation, NULL and default as they are; a second run changes nothing; the setup SQL takes the same width. The step's time is measured on `orders` and `contacts` with several hundred thousand rows and written in the PR.
- Only these ten columns are approved. Another varchar(50) column that receives a copy of an address line is named in the PR, not changed. A column that is part of an index is checked against the index's byte limit first; if it does not fit, the step stops there and the question comes back.

## How did the architect settle the rest? (architect, 2026-12-22)
- One function says the limit; the boxes' `maxlength`, the Site API's text limits (`api/api-text-field-limits.md`), the marketplace import's split and the autocomplete's neighbourhood rule (`commerce/address-autocomplete-mahalle.md`) read it. The boxes do not grow on the screen.
- Carrier drivers keep splitting by their own limits: no line a driver sends gets longer and no part is lost.
- Printed documents and labels are tried with a line of 255 characters.
- Two PRs in turn: the step, the setup SQL and the limit function; then the places that follow it.

Related: docs/memory/commerce/address-autocomplete-mahalle.md, docs/memory/api/api-text-field-limits.md
