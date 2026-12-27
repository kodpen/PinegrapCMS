---
name: assistant-chain-order-money
description: An order marked as paid (paid) or its refund given as store credit (credit) by an assistant: rights, the amount on the card and at the press, what counts as done, mails
---

## Which actions are there, and what does each run?
- Kind `order` of `ws_change_types()`; code in `includes/workspace/change_order_money.php`, reached through the document actions (`assistant-chain-order-documents.md`), so both are tier 3: only a person's own press applies one.
- `paid`: the order screen's Payment Received, `pg_order_record_payment()`. `credit`: "Give it as store credit" of Mark refund as processed, `pg_credit_refund_cancelled_order()`.
- The shop's right alone is asked for, as the order screen asks.

## Which amount is applied?
- The one on the card. It is worked out when the change is proposed, kept with it and worked out again at the press; another amount now writes nothing, and the refusal names the new one.

Related: docs/memory/workspace/assistant-chain-order-documents.md, docs/memory/workspace/assistant-chain-apply.md, docs/memory/commerce/store-credit-refunds.md
