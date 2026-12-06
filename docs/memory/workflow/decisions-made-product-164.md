---
name: decisions-made-product-164
description: Decisions made, product part 164 (2026-12-05): Import Tracking Numbers marks every line of an order it gives a tracking number shipped in full
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-163.md`.

## Does Import Tracking Numbers mark the order's lines shipped? (owner, 2026-12-05, agent channel poll 44, message 528)
- Asked for issue #13380 (PR #13437). An order given a tracking number by the file (`import_shipments.php`, `pg_shipping_import_order()`) stayed "not shipped": its lines showed 0 shipped, the reports and the dashboard counted it as not shipped, while the customer may already have had the shipping e-mail.
- Owner: "Tam gönderildi saysın". Not chosen: only when the import's shipping e-mail switch is on; as today.
- Decided: the import marks every line of an order it gives a tracking number shipped in full, as View Order's "Mark as shipped" and "Mark Shipped Selected" do (`decisions-made-product-123.md`, poll 264).
- Only an import run after the update changes: stored orders are not touched.
- Who ships an order in parts lowers a line's shipped quantity on View Order afterwards.

## What are the architect's readings, not his words?
- "Shipped in full" writes for the lines what "Mark Shipped Selected" writes; what the import itself reads from the file (the tracking number, the carrier) and its shipping e-mail switch stay as they are.
- An order left "not shipped" by an import after this is a fault, not a choice: the option "one file row is one parcel, the order waits to be marked on the screen" was offered and not chosen.

Related: docs/memory/commerce/shipping-today.md
