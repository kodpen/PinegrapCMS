---
name: decisions-made-product-325
description: Decisions made, product part 325 (2026-12-23/24), architect: an order is shipped by facts, a donation takes no delivery note, joins wait for a flow, contact import and merge, the buyer's sheet
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-324.md`.

## When do an order's pills and filters say Shipped or Delivered? (architect, 2026-12-23, #19046)
- By facts only. An address is Shipped when every line's shipped quantity is full, or it has a parcel and no line holds a figure below its quantity; Partially shipped when a figure is above zero and below (`decisions-made-product-398.md`); Delivered when every parcel is delivered and nothing is left to ship.
- `ship_tos.ship_date` and `delivery_date` are the checkout's estimates and make nothing by themselves (#3454, #3574, `decisions-made-product-299.md`). Before, a new order read "Delivered" on its estimated day with nothing sent.
- One rule for the order screen's pills, the quick filters, the main menu count and the shipping report. An order where staff typed only a date reads "To ship", as the dashboard has it.
- Left open: an address with no parcel cannot read Delivered; a job of its own.
- A shipping method with no handling and no transit time gives no estimate: none is shown and none is stored (2026-12-24).

## Does a donation enter a delivery note? (architect, 2026-12-24, #19133)
- No. A donation product's line enters no delivery note; an order of nothing but donations is offered none and refused one on the documents card, on New Delivery Note, from its invoice and in `POST /erp/waybills`.
- It narrows `decisions-made-product-309.md`, whose reason is goods carried away from the counter. Every other line stays as that part says.

## What does a purchase order do with a save from an old screen? (architect, 2026-12-23, #19045)
- What Edit Quote and Draft Invoice do: the shown-hash check refuses the first save with their message, and the second press replaces. The hash covers the lines, so a line somebody else added is a change the save sees.

## What happens to people who join a group faster than a flow may start? (architect, 2026-12-24, #19150)
- They wait: joins over the hourly limit start in the next hours, in the order the people joined, and the flow's runs say how many wait. Before, an import of 639 contacts started 60 runs and dropped the rest without a word.
- The brake still stops a chain, a run started by another run.

## What does Import Contacts do with a person who is already a contact? (architect, 2026-12-24, #19151)
- They join the ticked group, except a list their address has left (`core/new-contact-keeps-opt-out.md`); the result counts them apart.
- Rows without an address are counted in the result; nothing is matched by phone and name, as two people of one firm share a phone.

## What does Merge do when both contacts carry a note? (architect, 2026-12-24, #19148)
- Both are kept, one under the other; the window says it when they do not fit, and nothing is cut without a word.

## What is the buyer's printed sheet called? (architect, 2026-12-24)
- "Order summary", sheet and button, under keys of their own. It shows the payment state the order page shows and the organisation's address.
- "Invoice" only where the ERP has issued the order's invoice and the buyer already has a door to that document. Why: the sheet read as a settled invoice for an unpaid order, with no number of its own, no tax number and no tax line.

Related: docs/memory/workflow/decisions-made-product-309.md, docs/memory/workflow/decisions-made-product-299.md, docs/memory/commerce/shipping-today.md
