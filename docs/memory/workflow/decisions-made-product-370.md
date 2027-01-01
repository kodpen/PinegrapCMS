---
name: decisions-made-product-370
description: Decisions made, product part 370 (2026-12-25, architect): a bought label and the customer's cancel, the cancel's stock default, the refund by lines, a bank line naming two accounts, a load's ceiling
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-369.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## May a customer cancel an order whose label is bought and whose parcel has not moved? (architect, 2026-12-25, #20664)
- No. The cancel stays closed with a reason of its own, `label_ready`, between `delivered` and `shipped`, and its own sentence: the label is ready, contact the shop. No paid label is lost and no refund runs by itself.
- `ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED` false lifts it as it lifts `shipped`. A return refused there no longer says that the order can be cancelled instead.
- A request to the shop in its place is no job now.

## Which orders get their stock back by default when staff cancel them? (architect, 2026-12-25, #20664)
- Those whose parcel has not left: the default asks `pg_shipment_left_shop()`, as every other reader does. A label's number before the parcel moved is not a shipped order.
- This reads the owner's rule of 2026-12-02 (`decisions-made-product-141.md`: on with no tracking number, off for a shipped one) by its purpose, goods that left; the switch and who may change it stay.
- Of an order sent in part (architect, 2026-12-25, #21063): the units that have not left go back by default on every path, counted by `pg_units_to_send()`, a set's components too. Where something has left, the box shows a second switch for the sent units, off, with their number. A restore takes again what was put back.
- The sentences that said "no tracking number" say "whose parcel has not left". The cancel box names a bought label that has not moved and links to it; nothing cancels a label by itself.

## Does View Order's refund by lines follow a return's steps? (architect, 2026-12-25)
- It is not a return, since nothing comes back, and it asks the readers a return asks: points, tickets and places, units to send, the noted lines, returns counted. No further terms are owed.
- Goods credited without coming back are "Refund without the goods" on a return (#20553). That job carries a test walking what giving a unit's money back does, for both ways.

## What does "the cheapest item" do with items that are not shipped? (architect, 2026-12-25, #20617)
- Under the scope "Recipient" they neither count nor are freed, as the other results of that scope read them. Under the scope "Order" a cart with recipients is judged whole.

## What does a bank line that names two accounts suggest? (architect, 2026-12-25)
- The invoices of both, whatever the accounts' names, and no account filled in by itself. The longer name wins only where one name contains the other, which is one account named twice.

## May a load's memory ceiling be raised for new code? (architect, 2026-12-25)
- No. A new file one screen, driver, job or module needs is loaded where it is needed; the loads were cut by entry point, 2026-12-25 to 2026-12-28 (`platform/request-memory-ceilings.md`).
- Architect (2026-12-31): the ceilings of all five loads stay until 2026.11.0 is cut, a cut's gain is the trains' room, and no PR adds a file to the general load. Architect (2026-12-28): the widget core stays in the general load (`core/widget-families-left.md`).
- A look and the pass it stands before take their condition from one function.

Related: docs/memory/commerce/customer-cancel-nothing-given.md, docs/memory/commerce/order-cancel-stock.md, docs/memory/platform/request-memory-limit.md
