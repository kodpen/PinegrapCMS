---
name: decisions-made-schema-112
description: Decisions made, schema part 112 (2026-12-25, poll 506), owner: an address of an order keeps when it was announced as delivered, ship_tos.delivered_told_at
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-111.md`.

## Is it stored that an address was announced as delivered? (owner, 2026-12-25, agent channel poll 506)
- Owner: "Evet, tek sütun". `ship_tos.delivered_told_at` INT UNSIGNED NOT NULL DEFAULT 0: the time the address's last goods arrived, 0 while its delivery was not announced.
- Why: nothing stored told whether an address was announced. The first tracked parcel of an order sent in two parts announced the whole order, and a spare part that arrived later opened the return period again.
- The upgrade fills it for every older address with a delivered parcel, with the time its last parcel arrived and only where it is 0, so no old order is announced again.
- How it is written and who reads it: `commerce/order-sent-in-parts.md`.

Related: docs/memory/commerce/order-sent-in-parts.md, docs/memory/release/open-version-creates-last-shape.md
