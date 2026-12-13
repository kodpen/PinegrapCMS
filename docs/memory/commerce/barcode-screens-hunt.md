---
name: barcode-screens-hunt
description: Bug hunt of the barcode stock screens (2026-12-13, #15317): units a decrease took, the location on each row, blank code, Read feedback, Enter, the phone table; what read clean
module: stock_sales
---

## Which area was hunted?
- `barcode_increase_inventory.php`, `barcode_decrease_inventory.php`, `barcode_menu.php` (a redirect to All Products) and the scan helpers in `includes/fn/stock_sales.php`. Opened on a sandbox at 1440 and 390 px, light and dark, with and without stock locations.

## What does a decrease's row show when the stock runs out?
- The units really taken (`pg_barcode_scan_taken()`: stock before minus after, never below 0), shown `-N`, or `0` when nothing was taken. The Summary's "Deducted Quantity" adds the same figure.
- A take smaller than the scan adds a note under the figure and to the status line (`pg_barcode_scan_short_text()`): "5 scanned, 2 taken: there was no more in stock." or "… : <location> had no more." The scan still succeeds (decided: a decrease stops at 0).
- Before: stock 2, a scan of 5 showed "-5" and counted 5; at a location holding nothing the row said "-5" while nothing moved.

## How does a row show the stock location?
- With locations the answer carries `location` and `location_quantity`; the row adds "<location>: N here." under the product name. The number columns stay the product's total. Before, rows scanned at two locations could not be told apart.

## What does Read do with a blank code or a bad quantity?
- The screen says "Scan or type a barcode." or "The quantity must be a whole number from 1 to 1,000,000." and sends nothing. Before, nothing happened at all.
- The quantity goes back to 1 only when a scan is sent; a scan the server refuses (unknown code, bin, bundle) gives the typed quantity back if the box still reads 1. Before, the reset ran first on every call (`$(…) != 1` compared a jQuery object, always true).
- The server refuses a blank code too ("Scan or type a barcode."); it was looked up as an empty product code.

## What does Enter do?
- Enter in the Manual Read or Quantity box (a phone keyboard's Go key) presses Read through `read_button.click()`, so the busy state still stops a double write. Before, only the sticky Read button read a typed code.

## How does the table fit a phone?
- Below md the "Inventory Quantity" (before) and "Transaction Time" columns are left out (`d-none md:d-table-cell`, header and rows), so the new stock stays on screen at 390 px.

## What read clean?
- Unknown code (alert "No product found…"), the code-of-two-products refusal, binned product, bundle, untracked product warning, the quantity reader, the location select and `pg_stock_requested_location()`, increase past the column's top, scans repeated quickly (each a real unit; Read is busy only for its own request), the session and token checks.
- No camera: the screens read a keyboard-wedge scanner or a typed code; there is no camera path to be refused.

Test: `tests/barcode_scan_screens_test.php`.

Related: docs/memory/commerce/barcode-stock-scan-checks.md, docs/memory/ui/barcode-scanner-detection.md, docs/memory/commerce/stock-locations-completion.md
