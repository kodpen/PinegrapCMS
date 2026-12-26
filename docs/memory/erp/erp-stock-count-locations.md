---
name: erp-stock-count-locations
description: An ERP stock count on a site with several stock locations counts them all together: what the screen says, where the difference goes, what a count of one shelf did
module: stock_locations
---

## What does a count set with several locations?
- The product's total (locations open to sale), not one location's figure; the note names the locations closed to sale to leave out: the difference to the total is written at the default location (`commerce/stock-locations-total-writers.md`).
- So a count of the store's shelf alone takes the warehouse's pieces off: warehouse 4, store 1, three counted in the store: the total became 3, warehouse 2, store 1.

## What does the screen say?
- An open count with two or more locations carries a note above the scan box, and in the confirmation of "Apply the count": count every location together, which location takes the difference, one location alone is corrected on the product screen (`erp_stock_count_locations_text()`).
- Each line lists where its pieces are under the product's name (`erp_stock_count_places_text()`).
- A count of one location would need a location on the count: a schema question, not taken up (#18845).

Tests: `tests/erp_stock_count_apply_test.php`.

Related: docs/memory/erp/erp-stock-count.md
