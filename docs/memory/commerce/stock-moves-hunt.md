---
name: stock-moves-hunt
description: Bug hunt of the stock history, the transfer between two locations and the product screen's last moves (2026-12-18): the five faults fixed, what read clean, what was left
module: stock_moves
---

## What was fixed?
- A transfer took a product in the Recycle Bin (screen and `POST /inventory/transfer`; the API's dry run said yes). `pg_stock_transfer()` refuses it as `recycled` ("The product is in the Recycle Bin. …", the barcode screens' sentence); the API answers 409 `already_recycled` before its dry run stop.
- The product screen's "Stock history" link filtered by SKU: a duplicate SKU from before the uniqueness check, or a SKU shaped like `#12`, opened another product's history, and the Transfer dialog was filled with that product. The link filters by `#<id>` and the dialog takes the filter's own text.
- A bundle's card listed the per-location rows seeded with the first location and never kept up; the card is left out for a bundle, as for an untracked product.
- A writer refusal the screen did not map (`location`, `product`, `too_many`) marked Quantity with "The transfer could not be saved."; `pg_stock_transfer_error_field()` maps every one and `too_many` says "The location the units go to cannot hold that many."
- The filter row's Filter and Clear filters buttons stood in a `lg:col-1` column; "Süzgeçleri temizle" ran past the row and the page scrolled sideways at 1440 px. The column is `lg:col-auto` and wraps to its own line.

- A refused transfer did not reopen its dialog (#16412): the inline script ran before the Bootstrap module set `window.bootstrap`. It waits on `pgUI.ready()`, and the first marked field carries `autofocus` so focus lands on it.

## What read clean?
- The transfer check (whole quantity ≥ 1, fractions, minus, zero, the same location, a turned-off or unknown target), the two halves in one transaction with the rows under `FOR UPDATE` (a second transfer waits and is refused on what is left), the total rewritten after a refused second half, the token on the form.
- The gate (`validate_ecommerce_access()` + `pg_stock_moves_user_may()`, the rows action through the same source), the filters, condition, period and back-to-list query, sorting, search, the export values, notes and who.

## What was left?
- `pg_stock_change()` does not check the `stock_moves` insert: a failed insert keeps the stock change without its move.
- Two transfers of one product between the same two locations in one second share a ref, so the history cannot tell the pairs apart.
- The product screen's card names a turned-off location without "(Off)", as the history's selects do.

Related: docs/memory/commerce/stock-locations-moves.md, docs/memory/commerce/stock-locations-hunt.md
