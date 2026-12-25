---
name: order-exchanges
description: Plan (owner 2026-12-25, polls 490 and 496): the buyer asks for another size or colour on a return, a linked order the return pays, an order sent again at no price; steps EX1-EX5
---
## What is built, and why?
- Before, a buyer who wanted another size returned the goods, was paid back and ordered again, paying shipping twice; a broken or lost parcel could not be sent again, as Create Order made counter sales only. The returns plan had left exchanges out by name.
- Owner (2026-12-25, poll 490): all three parts, in this order. Poll 496: four columns, the buyer picks the variant.
- The old order's lines are never changed: its invoice, points and commission hang on them. An exchange order and an order sent again are orders of their own that name the order they follow.
- The rules every step keeps: `plans/order-exchanges-rules.md`. Priority 6.

## Which steps?
- **EX1** The schema step (its turn on the migration file is marked in the agent channel) and the wish: on the buyer's return form each line reads "Money back" or "Another size or colour" with the product's other variants that can be bought now; the staff's request form and the API take the same. The return's screen and list show the wish.
- **EX2** "Make the exchange order" on a return's screen: the order, its price and shipping, what the return pays, the difference asked for or given back, the mails. The setting for an exchange's shipping.
- **EX3** "Send again" on View Order: the lines picked from the order, no price, a reason, the address of the delivery, shipped as any order.
- **EX4** The order view widget and the classic order view name the chain both ways; the API resource fields and moves, the MCP tools, the webhook and flow events; the readers that count orders tell these apart.
- **EX5** Close-out by the architect: the lasting lines to `commerce/`, `order-returns-scope.md` corrected, this plan deleted.
- Each step waits for the one before it; EX3 shares no file with EX2 and may run beside it after EX1.

## How is each screen put together?
- The return form keeps its look; under a line's quantity box two radio rows, "Money back" (chosen first) and "Another size or colour", the second opening a select of the variants with their price difference, if any.
- The return's screen gets a card "Exchange" under the lines: what the buyer wished per line, each line's variant as a select staff may change, the sums (what the return is worth, what the new lines cost, shipping, the difference), the button "Make the exchange order". Before the goods are back a sentence says so above the button. Once made, the card names the order as a link.
- "Send again" opens a modal on View Order: the order's lines with a quantity box each, the reason as radio rows (Arrived broken, Lost on the way, Wrong item sent, Another reason with a text box), the address read-only with "Change". The new order opens when it is made.
- View Order shows a line under the heading for an order that follows another ("Exchange for order …", "Sent again for order …") and, on the first order, the orders that follow it.

## What is not in it?
- Changing an order's lines after it is placed.
- An exchange for another product by the buyer's own pick; staff may put any product on the exchange order.
- A claim against the carrier for a lost parcel.
