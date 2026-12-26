---
name: dashboard-v2-shop-stock-part
description: The Stock part of the new dashboard's Ecommerce Summary card (DP2): the one query it shares with widget 3, the three tiles, the out of stock link and its gate, the narrow layout
---

## Where does the Stock part read from?
- `shop`'s part `stock` ("Stock", on at first, `every` 0: read with the card): `pg_dashboard_stock_summary()` in `includes/dashboard/widgets/widget_9.php`, beside `pg_dashboard_ops_stock_counts()`. It is widget 3's one query moved out; widget 3 calls it, so both dashboards show the same figures.
- The row is cleaned by the pure `pg_dashboard_stock_summary_from_row()`: products tracked, their pieces, the stock value (`products.price` times `inventory_quantity`, with what lies closed to sale (`commerce/stock-closed-in-reports.md`), minor units, rounded never cut), out of stock. A failed query reads as zero.
- Out of stock is not filtered on inventory and leaves products off sale and the Recycle Bin out, as the products list and the Operations Desk lane count it.
- The figures are now, whatever the card's period. A part off reads nothing: the answer has no `stock`.

## What does the card draw?
- The pure `pg_dashboard_v2_shop_stock($summary, $can_list)` (`cards/shop.php`) gives the kicker and three tiles: "Products tracked" ("Stok takipli ürün": every product whose stock is tracked, those at zero too; it read "Products with stock 4" beside "Out of Stock 2" until #13151) with "N pieces" under it, "Stock Value" with "At the current selling price", "Out of Stock" with "Not selling" (rose, value too) or "All in stock" (quiet at zero).
- `pgDash.renderers.shop` draws them after the best sellers with `pgDash.tiles()` in `.pg-dash-shop-stock`: three in a row; on an S card or a one-column dashboard (under 38rem) three rows, label left and figure right.
- "Out of Stock" links to `view_products.php?filter=out_of_stock_products` for the `shop` gate, the reader the Operations Desk card gives that link. `pgDash.tiles()` draws any tile with a `url` as a link with an arrow after its label.

## Which tests hold it?
- `tests/dashboard_v2_shop_test.php`: the summary row cleaned and rounded, the tiles from a fixed summary, zero, no link without the gate, the part in the registry. `tests/dashboard_counts_match_lists_test.php` counts the live filter in widget 9 now, none in widget 3.

## Are bundles counted?
- Not in products tracked, pieces and value: a bundle's stock is worked out from its parts, which are counted (#20264). Out of stock counts them.

Related: docs/memory/ui/dashboard-v2-shop-cards.md, docs/memory/ui/dashboard-v2-edit-mode.md, docs/memory/ui/dashboard-card-parts-drawing.md
