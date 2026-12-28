---
name: assistant-chain-money-hunt
description: Bug hunt of the assistant's changes that move money (payment, refund, return invoice, booking deposit, payment reminder): what was fixed, what read clean, what is left
---

## What did the hunt of the assistant's money chains find?
- Read from the request over the card, "Apply" and "Undo" to the record, the totals, the ERP balance and the mails (#22465, 2026-12-28). Two faults, both in the steps of an invoice; no money was written twice.
- Part payments of one invoice in one chain: the second part was refused as changed, and "Try again" refused it for ever; two parts over the open amount were taken into the card. Now each is laid on what the ones before leave: `assistant-chain-payment.md`.
- An invoice step stopped because the draft or the address changed stayed stopped for ever, as only steps with the action `update` were laid again. Now `issue`, `payment` and `email` are too, and the card keeps the refusal's own reason: `assistant-chain-invoice.md`.

## What read clean?
- The press: the chain's lock and position check, a step that died, skipping and leaving, two presses of one card.
- The receipt (`erp_post_receipt()`): row lock, cancelled invoice, other currency, closed period, open amount compared, one transaction.
- The refund of an order and of a return, store credit, the return invoice (`erp_invoice_return()` reads what is left again under the row lock), a cancelled order's money: each is written under its lock and compared with what the card showed.
- A booking cancelled with its deposit, in either order of the steps and with the first one skipped.
- The reminder: one an account a day, under the lock of the automatic run.
- These were read in code and by the unit tests, not tried on a running site.

## What is left as it is?
- A payment and then a reminder to the same account in one chain: the reminder is refused, as what the account owes changed, and has to be asked for again. That is the rule of `assistant-chain-overdue-reminder.md`; nothing wrong is mailed.
- The refund of an order and the refund of a return of that order in one chain: the later is refused at the press, and no money is sent.

Related: docs/memory/workspace/assistant-chains-overview.md, docs/memory/workspace/assistant-chain-apply.md
