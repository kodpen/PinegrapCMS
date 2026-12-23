---
name: decisions-made-schema-88
description: Decisions made, schema part 88 (2026-12-23): subscriptions gains the nullable column address_book_id, the delivery address chosen for a subscription's renewals
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-87.md`.

## May the open version add a column for a subscription's chosen address? (owner, 2026-12-23, agent channel poll 393, message 6140)
- Why asked: a renewal copied the first order's address every time, so a customer who moved went on receiving at the old one (#18856). The behaviour the owner chose is in `decisions-made-product-316.md`; it needs a place to keep the choice.
- Owner (2026-12-23): "Abonelik adresini tutar, değiştirilebilir", the option that named the column.
- Decided: `subscriptions.address_book_id`, INT UNSIGNED, nullable, with `install_add_column()` in the open version's step and in `baseline.sql`, after the step of part 87. Rerun twice on a dev database.
- NULL means no choice: the renewal uses the first order's address. No index: the column is read with its own row.
- Nothing is filled in backwards, and the column is no foreign key: a deleted entry is met at the renewal, which falls back.

Related: docs/memory/commerce/subscriptions.md, docs/memory/plans/subscription-address.md
