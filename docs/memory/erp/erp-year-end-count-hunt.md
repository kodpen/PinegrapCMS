---
name: erp-year-end-count-hunt
description: Bug hunt of the shelf count at the year's end: a count while the site sells, its approval, the stock value on 31 December, a mistake put right; what was fixed, read clean and left
---

## What was followed in the year-end count?
- One count on the last Sunday of the year, on a sandbox: products with variants, a bundle, an untracked product, two stock locations, pieces of orders not yet sent, goods on their way from a supplier. Two people count while the site sells; the count rests overnight, is applied, is corrected the next day and is looked up a year later.

## What was fixed? (PR #19307, `includes/erp/stock_count_screen.php`)
- Pieces of paid orders waiting to be sent turned sellable again when they were counted: `erp-stock-count-scan-stock.md`.
- An applied count showed the difference it wanted, not the one made: with stock locations a decrease takes only what the default location holds. The line now reads the stock history (ref `erp_count:<id>`) and says "The stock became 4, not 3".
- Two people on one count: a correction typed on an older screen set back a read made since. It is refused for that product, which is named; the others are saved.
- A correction typed in the list and not saved was lost by the next scan: the changed boxes go with the scan and are saved first.
- A product deleted later left the count without a trace while the Counts list still counted it: its line stays as "Deleted product #id".
- The Summary names who applied the count; Cancel the count after somebody else applied it says it did nothing.
- A code that is one product's barcode and another's product code was counted for the first; it is refused as on the barcode screens (`pg_barcode_scan_product()`).
- The stock history's Reference showed `erp_count:50` or `erp:40`: it names the stock count or the invoice, linked for a user with the ERP right (`pg_stock_move_refs()`, `includes/fn/stock_moves.php`).

## What was read and is right?
- An unknown code, a decimal comma (`2,5`), a 600-line count saved in one post.
- Bundles and the marketplaces follow an applied count; the daily low stock notice reads the new stock.
- The ERP stock screen and the accountant's pack value the stock by the same formula, products in the Recycle Bin included.

## What is left?
- Units of orders still waiting for their payment are on the shelf and not in the stock, but the short pick's reader leaves them out, so counting them makes them sellable again.
- The count shows no value of its differences.

Related: docs/memory/erp/erp-stock-count.md, docs/memory/erp/erp-stock-count-scan-stock.md, docs/memory/erp/erp-purchase-stock-count-hunt.md, docs/memory/commerce/stock-two-places-hunt.md
