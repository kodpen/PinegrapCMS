---
name: assistant-bulk-cards-hunt
description: Bug hunt of one assistant card that changes many records (orders, reminders, tasks, plan items, records by filter): what was read, what was fixed, what is left
---

## What did the hunt of the cards of many records read?
- The one engine that works the rows (`includes/workspace/bulk.php`, `bulk_work.php`) and the kinds that stand on it, from the proposal over "Apply", "Apply … alone" and a run cut off to "Undo".

Related: docs/memory/workspace/assistant-bulk-work.md, docs/memory/workspace/assistant-chain-many-orders.md
