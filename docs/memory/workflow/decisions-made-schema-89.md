---
name: decisions-made-schema-89
description: Decisions made, schema part 89 (2026-12-23): erp_waybills gains nine account columns, the customer's name, tax details and address as they were when the delivery note was made
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-88.md`.

## May the open version add columns that keep a delivery note's customer details? (owner, 2026-12-23, agent channel poll 395, message 6187)
- Why asked: a delivery note drawn again (a cancelled one, or one with no kept PDF) took the customer's name, tax details and address from the account as it is today, so a note changed after its account did. An invoice keeps its own copy in `erp_invoices`; the note had none.
- Owner (2026-12-23): "Sütunlar eklensin".
- Decided: `erp_waybills` gains `account_title`, `account_tax_number`, `account_tax_office`, `account_address`, `account_district`, `account_city`, `account_state`, `account_country_code` and `account_postcode`, each with the name and type of its column in `erp_invoices`.
- With `install_add_column()` in the open version's step, appended after the steps already in the file, and in `baseline.sql`. Rerun twice on a dev database.
- No `account_email`: the note prints no e-mail address. No index: the columns are read with their own row.
- Filled when the note is made, by the rule the invoice keeps for its copy.
- Nothing is filled in backwards: an older note holds them empty and reads the account as before.

Related: docs/memory/erp/erp-waybill-per-address.md, docs/memory/erp/erp-account-whole-address.md
