---
name: decisions-made-product-367
description: Decisions made, product part 367 (2026-12-25): owner poll 522 on Commerce switched off; architect: a commission after a currency move, an employee who leaves, cancelled orders in My Account
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-366.md`.
- The first entry is the owner's; the others are the architect's, settled on a coordinator's question.

## What goes on while Commerce is switched off? (owner, 2026-12-25, agent channel poll 522, message 8210, #20623)
- Before: nothing could be bought, but the nightly job went on charging subscriptions, a connected marketplace went on selling, and Subscriptions, Returns, refund reminders, parcel tracking and a customer's old orders were closed.
- Asked with three choices: three states (On, Stop selling, Off); two states and renewals wait while off; two states and renewals go on. Owner: "İki durum, Kapalı'da yenileme beklesin".
- Off closes the selling everywhere: the shop, the API's order routes, a marketplace (no stock is sent). Architect: the counter (Create Order, "Add Local Order") stays open while the ERP is on.
- No renewal is charged while it is off. The count of waiting renewals stands beside the setting and on Subscriptions. Switched on again, nothing missed is charged: each subscription goes on from its next date.
- What the shop still owes stays reachable while it holds something: Subscriptions for staff and for the customer in My Account, returns and a return request, refund reminders, parcel tracking and the carrier's webhook, a customer's old orders, printed order and store credit balance. A part with nothing in it stays closed.
- One function answers whether a part is open while the shop is off; no screen asks the switch itself. No column and no third state.
- A shop that only stops new sales and keeps charging its subscribers switches its products off; the setting's help line says so.

## What is a commission paid before a base currency move due at when set back to Payable? (architect, 2026-12-25, #20620)
- The save that sets it back converts its amount at the move's rate, with `round()`, and writes a Site Log line naming both figures.
- Whether it was paid before a move is read from its paid date; several moves since are applied in order; one paid after the last move is never converted, so the same row converts once.
- This replaces the sentence that such a commission stayed at its old figure.

## How is the work of an employee who leaves found and handed over? (architect, 2026-12-25, #20613)
- The counts of the question before an account is deleted are links; My Tasks filters by person and offers people who left while they hold open tasks.
- The question before disabling names the open tasks as the one before deleting does. Both name the flows of other people that name the person, as a count with a link; a flow itself is taken over by a Manager (`decisions-made-product-297.md`).
- "Hand over the work" on Edit User is a job of its own: open tasks and customer visits ahead, a tick for each kind, to one colleague, through the functions the task and plan forms use, everybody told once. Bookings stay one by one (`decisions-made-product-323.md`).

## Where does My Account list cancelled orders on a site with its own layout? (architect, 2026-12-25, #20633)
- Where the site's layout file never names the cancelled orders and the buyer has one, the built-in block is printed under the page, as the returns block is (`commerce/order-returns-classic-view.md`). The file is not written to.
- Never in a page drawn as an e-mail; a buyer with none sees the page as before.
- A form's double opt-in holds the contact group for the click and nothing else; the folder is what the form gives its sender. No fault.

Related: docs/memory/commerce/base-currency-move-balances.md, docs/memory/workflow/decisions-made-product-368.md
