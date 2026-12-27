---
name: decisions-made-schema-127
description: Decisions made, schema part 127 (2026-12-26, owner polls 571, 575, 576, 577): a pack row for each parcel, what a return paid on an exchange, an order's staff note, ws_standing_leaves
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-126.md`.

## How many pack rows does an address get? (owner, 2026-12-26, agent channel poll 571, answered in his own words)
- Asked because an address can leave in two parcels and `order_packs` held one row an address. His answer: "lansam sonrası çoklu depo desteği de gelmesi planlanıyor o zamana ek hazırlık ya yapabiliriz bilgine önerdiğin yolla ayarla".
- So, before the release: `order_packs.parcel_no` (SMALLINT UNSIGNED, 1), unique on `ship_to_id, parcel_no` in place of `uniq_ship_to`, and `shipment_labels.pack_id` (INT UNSIGNED, 0, with a key).
- Architect's reading of his second sentence: `order_packs.location_id` (INT UNSIGNED, 0 for the order's) in the same step, written from the wave and given back by the pack's own record. No choice of a warehouse, no splitting, no new screen: a plan of its own after the release.
- Rows of today: parcel 1, the wave's location, a label's pack only where the address has exactly one. A parcel's number is a name, never an order of sending. A label without a pack stays valid.

## Where is what a return paid on an exchange order kept? (owner, 2026-12-26, agent channel poll 575)
- "Siparişe bir sütun eklensin": one column of `orders` in integer minor units, written once when the exchange order is opened. Not chosen: a row in `order_refunds`, which about 40 files read as money sent back.
- It adds to poll 496 ("no table of payments", `decisions-made-schema-110.md`).

## Does an order get a staff note? (owner, 2026-12-26, agent channel poll 576)
- "Evet, siparişe personel notu gelsin": a free text column of `orders`; `orders.notes` stays the buyer's. Not chosen: only the reason of a resend kept; no column.
- Architect: shown and edited on View Order by who may edit the order; never shown to the buyer, in no mail and no feed. The reason's words of an exchange or a resend go into it. Cleared by an erasure as the order's other free texts are.
- Both `orders` columns come in one step.

## Where is a standing permission of an assistant kept? (owner, 2026-12-26, agent channel poll 577)
- The question said the table is needed whichever way he chose; the decision is in `decisions-made-product-400.md`.
- Architect: `ws_standing_leaves` (id, user_id, channel_id, assistant, kind, given_by, given_at), unique on user, channel, assistant and kind, a key on given_by. A person's row has channel 0, a channel's row user 0, the site's row both 0.
- Taking back deletes the row; a deleted or erased person's rows go, as owner and as giver.

Related: docs/memory/workflow/decisions-made-product-400.md, docs/memory/commerce/order-exchanges-scope.md
