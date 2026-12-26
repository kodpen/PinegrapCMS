---
name: assistant-chain-return-quote
description: The chains of a return request and of a sales quote: a return's moves as steps of one chain, the invoice a quote's step hands on, can_now of both, where a new step is added
---

## How does a chain carry a return through its moves?
- A return's moves all set `status`, so its kind declares `follows` (`ws_ai_store_kinds()`): a step on a record of such a kind is laid on the record as the earlier steps of the chain leave it, not as it is now (`ws_change_chain_followed()`, `includes/workspace/change_chain_records.php`).
- Approve, received, refunded are three steps of one card. A step the state before it does not allow is refused at the proposal, with the return screen's own words.
- Each such step needs the one before it (`after`): a step left out alone is refused while a later one stands on it.
