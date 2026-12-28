---
name: assistant-chain-order-part-paid
description: A part payment on an order that waits for its payment, proposed by an assistant (order, action paid, with an amount): which function writes it, what is asked, what is refused
---

## What does `paid` do with an amount?
- An amount smaller than what is open records that part as a receipt on the order's invoice, through `erp_post_receipt()`, the function of Record a Receipt. The order keeps waiting and reads "Partially paid".

Related: docs/memory/workspace/assistant-chain-order-money.md, docs/memory/workspace/assistant-chain-payment.md, docs/memory/erp/erp-order-part-payment.md
