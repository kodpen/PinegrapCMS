---
name: decisions-made-schema-112
description: Decisions made, schema part 112 (2026-12-25, poll 506), owner: an address of an order keeps when it was announced as delivered, ship_tos.delivered_told_at
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-111.md`.

## Is it stored that an address was announced as delivered? (owner, 2026-12-25, agent channel poll 506)
- Owner: "Evet, tek sütun". `ship_tos.delivered_told_at` INT UNSIGNED NOT NULL DEFAULT 0: the time the address's last goods arrived, 0 while its delivery was not announced.
- Why: nothing stored told whether an address was announced. The first tracked parcel of an order sent in two parts announced the whole order, and a spare part that arrived later opened the return period again.
- The upgrade fills it for an older address whose parcels all arrived, with nothing left to send and no gap of more than 60 days between its parcels: the time of its last arrival, only where it is 0 (architect, 2026-12-25). The others stay 0 and read as before, because the return period runs from the last goods: a part still to come would arrive after its period ended, and a repaired piece would open the return of an old sale again.
- How it is written and who reads it: `commerce/order-sent-in-parts.md`.

Related: docs/memory/commerce/order-sent-in-parts.md, docs/memory/release/open-version-creates-last-shape.md
