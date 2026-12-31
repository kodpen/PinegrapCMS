---
name: order-restore-says-missing
description: What Restore Order says it could not give back, before and after: units missing in stock, the booking that stays cancelled, the subscription that is not started again; one list of sentences
module: order_view
---

## Which sentences does a restore say, and who builds them?
- One function, `pg_order_restore_notices()`, gives them all after a restore, from what the restore itself found.
