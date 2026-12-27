---
name: assistant-chain-return-open-label
description: A return opened for an order and its carrier label as changes an assistant proposes: what the card says, one label however often it is pressed, the chain "open, approve, label"
---

Code: `includes/workspace/change_return_open.php`, loaded where a return's card or write needs it.

## How does an assistant open a return?
- Kind `return`, action `create`: `order_id`, `ship_to_id` (only where the order has several deliveries), `lines` (order item id and how many), `reason`, `customer_note`, `notify`. The write is `pg_return_staff_record()`, the road of `add_return.php`, with the shop's right.
- What the form asks before it records is one function for both: `pg_return_staff_asked()` (`includes/fn/returns.php`): whole quantities, what is left on a line, the delivery, and which timing rule of the customer's the return breaks.

## What about a return after its time?
- The card says the sentence of the form and carries a tick (`workspace-change-choices.md`); without it nothing is recorded. A chain waits at that step.

## How is one label bought however often it is pressed?
- Action `label` runs `pg_return_create_label()`: an approved return, no active label, a service that is on. A label that is there already is the step's result, never bought again.
- A service that did not answer an earlier try leaves the card refused and names the return's screen, where the question is asked.

## What does the customer get?
- `notify` mails that the request was received; the approval mails the decision and the label mails the code. The card says each of them.

## How does the chain name the return it opens?
- "open the return, approve it, make its label" is one card. Steps two and three have `id` `step:1`; each is checked on the return as the steps before it leave it (`ws_change_chain_left_return()`).
- The tool's answer names the return and the order by number, never the customer.

Related: docs/memory/workspace/assistant-chain-return-quote.md, docs/memory/workspace/assistant-chain-order-label-restock.md, docs/memory/commerce/order-returns-staff-request.md, docs/memory/commerce/shipment-label-returns.md
