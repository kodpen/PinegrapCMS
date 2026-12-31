---
name: cancelled-order-restored-hunt
description: Bug hunt of a cancelled order taken back with Restore Order (2026-12-31): what the cancel took and the restore gives back on every path, what was fixed, read clean and left
module: ecommerce
---

## What was looked at?
- An order cancelled and restored from View Order, the site API and the Workspace, once and twice in a row, with several kinds of lines, with a part refunded or returned before, and with its stock or places sold meanwhile.

Related: docs/memory/commerce/order-restore.md, docs/memory/commerce/order-cancel-hunt.md
