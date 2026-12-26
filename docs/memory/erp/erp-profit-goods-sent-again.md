---
name: erp-profit-goods-sent-again
description: Goods sent again in Profit and loss: the cost of an order sent again at no price stands in a line of its own, counted once whatever the switch or a hand-made invoice says
---

## What does the line "Goods sent again" count?
- Architect (2026-12-26): the cost of what left the stock for an order sent again (`orders.follows_kind` = `resend_*`), in the month of the stock move, in a line of its own and never inside the cost of goods, so the margin of what was sold stays readable.
- An invoice issued by hand for such an order takes the cost over and the line leaves it out: counted once, always.

Related: docs/memory/erp/erp-profit-goods-lost.md, docs/memory/erp/erp-profit-report.md
