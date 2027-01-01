---
name: change-order-state-card
description: What the card of a change that cancels or restores an order, or refunds a return, says before the press, which function gives each sentence, and when it says nothing (#24230)
module: assistant_panel
---

## What does a card say before it cancels an order?
- What the cancel does to that order, read when the card is drawn (`ws_order_cancel_warning()`, `includes/workspace/change_order_state_warning.php`): the sum and who gives it back (`ws_order_money_ahead()`), "The customer gets an e-mail." or "No e-mail is sent.", each subscription that ends, the gift cards, folder access and membership days taken back, the stock, the booking.
- Nothing of money where none goes back: an unpaid transfer, an order refunded in full, a counter sale.
- A step of a chain leaves the money to the question before the chain, which takes off what other steps give back (`assistant-chain-money-ahead.md`).
- A folder is not named; a subscription only to who may read it, else "A linked subscription is cancelled too." (`workspace-change-warning-by-right.md`).

## And before it restores one?
- The list of Restore Order's question (`pg_order_restore_sentences()`) after the e-mail's sentence (`ws_order_restore_warning()`). One that names a record the reader may not read is left out, and the card says that the order's screen lists more.
- No e-mail where the cancellation wrote to nobody or its e-mail failed.

## And before it refunds a return?
- How the money goes (payment service, store credit, recorded by hand), the e-mail, and for the payment service that it does not come back (`ws_return_refund_warning()`). An amount of 0 says that no money goes back.

## When does the card say none of it?
- Once it is decided: the applied card says what really happened (`change-order-cancel-money.md`, `workspace-change-said-by-right.md`). Also when the order or return takes the move no more: the press says why.

## Which symptoms did it fix?
- Every cancel read "Cancelling tries to refund the payment and e-mails the customer.", for a counter sale too, and after the press beside "NOT refunded automatically".
- A return's refund and a restore have no way back or write to the customer, yet went through at one press: a card without a warning asks nothing (`ui/assistant-card-asks-once-more.md`).

Tests: `tests/workspace_change_order_state_warning_test.php`, `tests/workspace_change_return_money_test.php`.

Related: docs/memory/commerce/order-cancel-box-effects.md, docs/memory/commerce/order-restore-says-missing.md, docs/memory/commerce/order-cancel-subscriptions.md
