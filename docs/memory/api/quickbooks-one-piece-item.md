---
name: quickbooks-one-piece-item
description: A line QuickBooks is sent as one instead of its quantity goes on a second NonInventory item of the product, "<SKU> (pg-<id>-sum)": which lines, its name, its pairing, returns
module: accounting_sync_quickbooks
---

## Which item does a line that goes as one go on at QuickBooks?
- A product's line that goes with Qty 1 at its amount instead of its quantity goes on a second item of the product, NonInventory: a price finer than a hundredth (`erp/erp-fine-unit-price-services.md`), an amount that does not divide by the quantity (a discount), a part of a unit. `pg_accounting_sync_quickbooks_one_piece()` decides, from the same split the line is sent with (`pg_accounting_sync_quickbooks_split()`).
- The product's own item takes every line that divides and every line of a single piece (one piece is then the truth). It is not looked for or made by a line that goes as one.
- A line without a product, or of a product deleted since, stays on `pg-charges`.
- Symptom before (#21654): a shop whose SKU was an Inventory item at QuickBooks lost 1 from its count there for 8,430 sold. Now the count is not touched by such a line, so the shop takes these goods out there by hand, in the full quantity.

## How is it named and found?
- "<item name> (pg-<product id>-sum)", 100 characters at most: the SKU is cut before the product's id, so two long SKUs that begin alike never meet. An SKU QuickBooks does not take gives "pg-<id> (pg-<id>-sum)".
- Paired in `accounting_sync` as kind `item`, local_table `products_one_piece`; requestid operation `item-<id>-sum`. Without a pairing it is looked for by name.
- One of that name that is Inventory is not taken, and one made inactive holds the name (6240): then "… (pg-<id>-sum-2)", looked for before it is made. Both names Inventory: the row fails with the reason.
- An item already paired is used without reading its type again: one the shop turns into Inventory at QuickBooks later is not noticed, as for the product's own item.

## Which account is it on?
- As the product's own item: made on the income account, a gift card product's on the Gift cards account. A change moves each of the two when it is next used (`item_account_products_one_piece`).

## Where does a credit note go?
- To the item the line was sold on, whatever its own quantity: an ERP return's line by `parent_line_id`, a gift card refund by the order's first line of that product (`sale_line`). So 1 of 3 sold as one comes back on the second item, and does not add to a count it was not taken from.
- Left: a part of a unit returned of a line sold on the own item goes there as one.

## Does Xero have the same?
- Yes, by the code: `pg_accounting_sync_xero_line()` sends such a line with Quantity 1 and the product's own ItemCode, and `pg_accounting_sync_xero_items_for()` takes the item it finds by code, tracked or not. Rarer there: an invoice's discount goes as DiscountAmount and a price of four decimals as it is, so it is a credit note's discounted line, a total that is not quantity × price, and a price Xero cannot take. Not changed.

Tests: `tests/quickbooks_one_piece_item_test.php` against a stand-in (`tests/helpers/quickbooks_stand_in.php`); no real company was tried.

Related: docs/memory/api/quickbooks-sync-driver.md, docs/memory/erp/erp-fine-unit-price-services.md
