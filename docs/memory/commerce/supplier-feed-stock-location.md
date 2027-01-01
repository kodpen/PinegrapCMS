---
name: supplier-feed-stock-location
description: A supplier feed's stock is the stock at the default location: compared with it and written there, the other stock locations never touched; what closed and reopened mean when they hold goods
module: supplier_feed_sync
---

## Which stock does a supplier feed's figure stand for?
- Architect (2027-01-01, #24294): the stock at the default location. It is compared with that and written there; the other stock locations are never touched. On a site with one location, or none, nothing differs: that figure is the product's total. A feed that names its own location would need a new setting.
- Before, the figure was compared with the total and written to the default location alone: with 5 at Main and 3 at Store a feed's 8 changed nothing, after one sale at Store the same 8 made Main 8 (total 10), and every later pull counted the product as changed or closed with nothing written.

## When does a feed close a product that is kept at several locations?
- Stock 0, or missing from the pull, sets the default location to 0. Whether the product is on sale follows its total, as everywhere: with goods at another location it stays on sale, counts as changed once and `closed_by_feed` stays as it was. With nothing elsewhere it counts as closed and gets `closed_by_feed` 1.
- A later figure reopens (counts as reopened) only a product with `closed_by_feed` 1 and a total of 0. One closed earlier whose other location got goods since counts as changed, and the mark goes.
- The same figure twice writes nothing and counts nothing the second time.

## Where is the default location's stock read?
- `pg_supplier_feed_products_of()` adds `default_stock` to a step's products with one query for all of them (`pg_supplier_feed_default_stock()`, in `supplier_feed_sync.php`). Not set without stock locations; a product with no `product_stock` row has its total there, as the writer seeds it; one with rows only elsewhere has 0.
- `pg_supplier_feed_stock_places()` gives here and elsewhere to the pull (`pg_supplier_feed_plan_item()`) and the test pull (`pg_supplier_feed_test_diff()`), so the drawer's "Stock 5 → 8" is the default location's too.

## Which places go by the feed's own figures, so nothing about locations?
- The choice between several feeds and the mass-drop brake: both weigh what the suppliers say. The brake counts a followed product at 0 as dropped even when goods elsewhere would keep it on sale: it guards against a broken list.
- The product's "Supplier feed" card, the feeds list and the API's feed routes show no stock; a run's counts are the pull's.

## What do the books count?
- The same rule: the units at the default location are the supplier's and worth nothing, those at the other locations are the shop's own (`erp/erp-stock-supplier-own-units.md`).

Tests: `tests/supplier_feed_sync_test.php`, `tests/supplier_feed_screen_test.php`.

Related: docs/memory/commerce/supplier-feed-sync.md, docs/memory/commerce/stock-locations-overview.md
