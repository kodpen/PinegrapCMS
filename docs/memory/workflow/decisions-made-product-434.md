---
name: decisions-made-product-434
description: Decisions made, product part 434 (2026-12-28): an assistant's change on a record in the Recycle Bin; what an exchange order still owes, on the order list and in flows; a paid order's invoice e-mail
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-433.md`.

## What becomes of an assistant's change whose record lies in the Recycle Bin? (architect, 2026-12-28)
- One rule for every kind that goes to the bin (product, stock, product group, page, file): what can be restored keeps its change waiting, what is gone for good closes it.
- A press refused because the record is in the bin writes nothing and leaves the card waiting with the refusal on it; after a restore Apply works. Before, that press closed the change as failed, and a restore did not help.
- Nothing is written to a record in the bin: a page's title and description are refused there too.
- Gone for good (deleted, or the bin emptied): the change closes at the next press and says the record was deleted. A waiting card still ends by its own decision time.
- A chain stops at its step as before. A delete of what lies in the bin already stays failed, with the reason on the card.
- The same holds already for an editor's change to a binned page (`designer/content-proposals-deleted-page.md`).

## What does the customer's list of orders say of an order that owes less than its total? (architect, 2026-12-28)
- Where what is still due differs from the total, as for an exchange order whose return paid a part (`commerce/order-exchange-press.md`), the list says it under the total ("$4.00 to pay"), on both layouts, in 2026.11.0.
- The figure comes from the one function the order's page asks, never from a sum made at the list. A design a person saved gets it only where the list widget can print it without a new element of the design.
- The "order received" message keeps the total: it names what was ordered and asks for no payment.

## May a flow name what an order still owes? (architect, 2026-12-28)
- Yes: a field "amount still due" in flows' conditions and texts, beside the total, which stays the total. No existing flow changes by itself; a shipped flow or text that asks for payment by the total moves to the new field.
- No schema. In 2026.11.0 if it is green before the cut, else the next version; the cut does not wait for it.

## What does the invoice's e-mail say of a paid order whose invoice waits for the receipt? (architect, 2026-12-28)
- That it is paid: no amount due, no due date, nothing asked, sent by hand or by itself, in 2026.11.0. What the customer is told follows the order's payment, as My Invoices does (`erp/erp-order-paid-invoice-open.md`); the same reader decides it, not a second rule.
- Invoices, Aging and the statement keep the invoice open until the receipt. Before, the mail read "Amount due $14.00" with a due date beside "paid" on My Invoices.

Related: docs/memory/designer/content-proposals-deleted-page.md, docs/memory/workspace/pinegrap-ai-design-writes.md, docs/memory/commerce/order-exchange-press.md, docs/memory/erp/erp-order-paid-invoice-open.md
