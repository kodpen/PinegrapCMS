---
name: marketplace-import-stopped
description: A marketplace order whose import an error or the end of the process stopped: the packages behind it are read, the half-written order is linked with a note, the cursor waits up to 30 minutes (#23474).
---

## What happens when an import stops halfway? (#23474)
- Both roads call `mp_import_order_caught()`: an error in one package is caught and the packages behind it are read. Before, a failed query (a lock wait) ended the job, the cursor did not move, and on the next run the package was passed over for ever: "Failed" with no reason and no button, or an order with no lines.
- `mp_import_settle()` decides: no order written → `failed` with the reason, so "Try again" takes it; an order written (found by `transaction_id`, held by no map row) → linked, `imported` with a note, a bell row and a log line. It is never written a second time: lines and stock may be there. The note keeps it out of auto-accept and the shipment report.
- A process that was ended leaves its row `importing`; `mp_import_settle_left()` settles it after an hour, at the start of the job.
- The cursor stays up to 30 minutes for packages an error stopped (`mp_sync_orders_held()`), so a passing lock heals by itself; after that they are named in the site log.
- Tests: `tests/marketplace_import_stopped_test.php`.

Related: docs/memory/commerce/marketplace-order-import.md
