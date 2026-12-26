---
name: xero-one-piece-item
description: A line Xero is sent as one instead of its quantity goes on a second untracked item of the product, code "<SKU> (pg-<id>-sum)": which lines, its code, its pairing, credit notes
module: accounting_sync_xero
---

## Which item does a line that goes as one go on at Xero?
- A product's line that goes with Quantity 1 at its amount instead of its quantity goes on a second item of the product that Xero does not track as inventory: a price Xero cannot take (more than four decimals, or 101 × 0.085, which ends in half a hundredth), a total that is not quantity × price and does not divide. `pg_accounting_sync_xero_one_piece()` decides, from the split the line is sent with (`pg_accounting_sync_xero_split()`).
- The product's own item takes every line that goes with its quantity (a discount and a price of four decimals do on an invoice) and every line of a single piece. A line without a product has no item.
- Symptom before (#21694): an SKU tracked at Xero lost 1 from its count for 101 sold. Now such a line does not touch the count: the shop takes these goods out there by hand, in the full quantity.

## What is its code, and how is it found?
- "<SKU> (pg-<product id>-sum)", 30 characters at most: the SKU is cut before the product's id, so two products never meet. An SKU with a quote or a backslash gives "pg-<id> (pg-<id>-sum)". The name is the product's.
- Paired in `accounting_sync` as kind `item`, local_table `products_one_piece`, sync_token the code; key operation `item-<id>-sum`. Without a pairing it is looked for by its code, so a lost answer makes no second one.
- An item of that code that is tracked (`IsTrackedAsInventory`) is not taken, and a 400 on making it (an inactive item may hold the code) is not repeated: then "… (pg-<id>-sum-2)". Both held: the row fails with the reason.

## What if the shop changes or deletes it at Xero?
- The pairing is used without a call. When Xero refuses the document (400), the second items it names are read by id (`pg_accounting_sync_xero_one_piece_changed()`): deleted or tracked since, the pairing is forgotten; another code, the pairing takes it. The row waits 15 minutes and goes again, past the 6 in which Xero answers its key with the refusal.
- One turned into a tracked item is not noticed while Xero takes the document: the answer's lines name the item's id, name and code only.

## Where does a credit note go?
- To the item the line was sold on, whatever its own quantity: an ERP return's line by `parent_line_id`, a gift card refund by the order's first line of that product (`sale_line`).
- A credit note takes no discount, so 3 sold at 5.00 less 1.00 on the own item would come back as 1. Whole units go as two lines a hundredth apart (2 at 4.67, 1 at 4.66), the tax shared (`pg_accounting_sync_xero_credit_lines()`).
- Left: a part of a unit whose amount does not come to its price goes back on the own item as one. A line sold as one before #21694 was on the own item; its credit note goes to the second.

## Which other documents name an item?
- None: a sent invoice is never updated, a cancelled one is voided by its id, a refund without lines names an item for a gift card's part alone.

Tests: `tests/xero_one_piece_item_test.php` against a stand-in (`tests/helpers/xero_stand_in.php`); no real organisation was tried.

Related: docs/memory/api/one-piece-item-rule.md, docs/memory/api/xero-sync-driver.md, docs/memory/erp/erp-fine-unit-price-services.md
