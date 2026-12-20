---
name: decisions-made-product-258
description: Decisions made, product part 258 (2026-12-19): the Geliver driver supports cash on delivery; an order paid on delivery is collected at the door for its unpaid remainder
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## Does the Geliver driver support cash on delivery? (owner, 2026-12-19, agent channel poll 317, channel message 4316)
- Before: Geliver lists `PTT_KAPIDA_ODEME` as a service, but the driver sent `productPaymentOnDelivery: false` for every shipment, so a shipping method set to that service failed on every label, and an order paid on delivery sent by another service was not collected (`commerce/geliver-basitkargo-drivers-hunt.md`, #16635).
- Offered: supported; not supported for now, the service not selectable. Owner: "Desteklensin".
- So: an order whose payment method is cash on delivery is opened at Geliver with collection at the door, and the amount collected is the order's unpaid remainder. Every other order goes without collection as before.
- The architect's, not his (channel message 4345, the answer under the poll):
  - The amount is turned from integer minor units with `round()`. An order in a currency Geliver cannot collect is refused with a sentence.
  - An order paid on delivery is never sent silently without collection: with no collecting offer the label is not made and says why.
  - An order split into several shipments is collected once, on the first label. A column to keep what was collected is a schema question and comes back to the architect.
  - Basit Kargo does not collect. What a label of an order paid on delivery does with a connection that cannot collect is the owner's decision in `decisions-made-product-268.md`: a confirmation first.

Related: docs/memory/commerce/geliver-basitkargo-drivers-hunt.md
