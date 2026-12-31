---
name: assistant-chain-return-open-label
description: A return opened for an order and its carrier label as changes an assistant proposes: what the card says, one label however often it is pressed, the chain "open, approve, label"
---

Code: `includes/workspace/change_return_open.php`, loaded where a return's card or write needs it.

## How does an assistant open a return?
- Kind `return`, action `create`: `order_id`, `lines` ("order_item_id x quantity"), `reason`, `customer_note`, `notify` (off when left out). The write is `pg_return_staff_record()`, the road of `add_return.php`, with the shop's right.
- A return is for one delivery, found from the lines; lines of two deliveries are refused. `read_record` of the order says in `can_now.return` which lines can come back, how many, and whether it is late.
- A line that reserved an event date is named with it, there and on the card (`pg_withdrawal_line_name()`): four nights of one stay read as one product, and neither the assistant nor the person who pressed could tell which one was given back (#22790).
- What the form asks before it records is one function for both: `pg_return_staff_asked()` (`includes/fn/returns.php`): whole quantities, what is left on a line, the delivery, and which timing rule of the customer's the return breaks.

## What if a line is named twice, or cannot be read?
- The return is refused with "Name what comes back in lines…", which lists what the order can still give back: `ws_return_open_quantities()` answers null. `lines` is marked `'each'` in `ws_return_open_fields()`, so `ws_change_value()` keeps both entries; without the mark "5 x 1" sent twice opened a return of one unit (#23902).
- In one text a comma before a digit ends no entry: "5 x 1, 79 x 2" and new lines are two lines, "5 x 1,79 x 2" is one that cannot be read and is refused.

## What about a return after its time?
- The card says the sentence of the form at a tick (`workspace-change-choices.md`, choice `late`); without it nothing is recorded and a chain waits at that step. The decision says that it was ticked.

## How is one label bought however often it is pressed?
- Action `label` runs `pg_return_create_label()`: an approved return, no active label, a service that is on. A label that is there already is the step's result, never bought again.
- Tried on MySQL with the press repeated five times at once and with three processes: one label row, one request to the carrier (confirmed 1, 2026-12-26). A press beside a running one is told to wait.
- A service that did not answer an earlier try leaves the card refused and names the return's screen, where the question is asked. "Try again" sends the carrier nothing.
- It is not undone from the card; it can be cancelled on the order's screen while the service allows it.

## What does the customer get?
- `notify` mails that the request was received; the approval mails the decision and the label mails the code. The card says each of them, and a mail that did not go is told at the press.
- A break between the label's row and the return's own code leaves the code unmailed; the return's screen shows the label.

## How does the chain name the return it opens?
- "open the return, approve it, make its label" is one card. Steps two and three have `id` `step:1`; each is checked on the return as the steps before it leave it (`ws_change_chain_left_return()`).
- The tool's answer names the return and the order by number, never the customer.

Related: docs/memory/workspace/assistant-chain-return-quote.md, docs/memory/workspace/assistant-chain-order-label-restock.md, docs/memory/commerce/order-returns-staff-request.md, docs/memory/commerce/shipment-label-returns.md
