---
name: erp-purchase-stock-count-hunt
description: The bug hunt of ERP purchase orders and stock counts (2026-12-17): the stale count screen, locked line writes, the API dry run's bundles; what read clean and what was left
---

## What did the hunt fix?
- A count screen opened before other scans sent every box back with Save the counts or Apply the count, and `erp_stock_count_save()` wrote each figure that differed from the line: reads scanned on the same count meanwhile (a second person at the shelf) were set back to the old figure, and the apply set the stock without them.
- Now each box carries the figure it showed (`counted_shown[id]`) and only boxes the operator changed are written (`erp_stock_count_changed_values()`). The API's remove and a form without the shown figures write every value, as before.
- `erp_stock_count_add()` and `erp_stock_count_save()` read the count's status without a lock and ignored a failed write: a scan racing an apply could change a line of an applied count, and the API's all-or-nothing items request committed when an insert failed. Both now lock the count row (`erp_stock_count_lock_open()`, the lock the apply takes first), refuse a count no longer open, and return the database error.
- The API's apply dry run (`POST /erp/stock-counts/{id}/apply`) counted a line whose product became a bundle as a change, while the apply skips it.
- Pinned by `tests/erp_stock_count_stale_screen_test.php`.

## What was read clean?
- Purchase orders: the draft from an order under the order's row lock, guarded status moves, progress by line key, refresh of partial/received from issued invoices, save refusals (account, expected date, editable only open/sent), API invoice and status endpoints, the read-only gate (every ERP POST passes `validate_erp_access()`).
- Average cost in `erp_stock_record()`: purchase side only, basis with pending moves, first purchase sets the cost of stock on hand, cancel resets the last cost (the average it left behind: `commerce/consignment-sale-hunt.md`).
- Stock count apply: count row and lines locked, one apply only, target by `scan_stock`, skipped untracked and bundle lines, location writer.

## What was left?
- A line scanned twice keeps only the stock of its last scan, so a sale between the two scans is not kept; a purchase between them whose pieces are scanned would be counted twice by keeping the first. Which pieces moved cannot be told; left as the owner's rule of 2026-12-05 states it.
- Cancelling a purchase order leaves its drafts; issuing one receives goods on a cancelled order (the order stays cancelled). Read as a product choice.
- A purchase move still waiting to be applied (`stock_applied = 0`) when a count is scanned and applied is counted again when it lands; the wait is normally only until the issue's own commit ends.

Related: docs/memory/erp/erp-stock-count.md, docs/memory/erp/erp-stock-count-scan-stock.md, docs/memory/erp/erp-purchase-orders.md
