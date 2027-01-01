---
name: product-off-sale-other-doors
description: Where a product goes on being sold after a group, the price shield, a supplier feed, a scheduled change, an Undo or a delete takes it off sale: what each of them says and where
module: product_off_sale
---

## Which other ways take a product off sale, and what do they say?
- They say the one sentence of [[product-off-sale-goes-on]], from the same facts. Before, only a switch of the product itself did (PR #20166).
- Many at once get one answer: "3 products go on being sold: Black tea, Green tea, Porcelain cup. Still sold in the bundle Tea set. 3 subscriptions go on renewing them." Only those that go on are counted; three are named, then "and 9 more" (`pg_product_off_sale_facts_named()`).

## What does a product group say when it is switched off?
- `pg_product_groups_going_off()` reads before the switch which products it will take off: a product another group on sale lists stays on sale and is not told. Several groups are read together: a product two of them list goes off with the second.
- Edit Product Group, Variant Sets, the status action (`message`, `message_html`), the Catalog Manager's Unpublish, `POST /product-groups/{id}` (`warnings`, in a dry run too) and the Workspace (card, decision, drawer, bulk) each say it once for the group.
- Edit Product Group stays open when its save would land where no panel warning is drawn.
- In the Workspace the group's writer answers `going_off`, which `ws_off_sale_facts_after()` reads. The card of a group says it while it waits; once applied the decision does.

## What do the ways without a person at the screen say?
- Price shield: the bell's text takes 250 characters (`PG_OPS_ALERT_DETAIL_MAX`), so fewer products are named, then the hint on putting one back goes, then the bundles are counted; the sentence is not cut.
- Supplier feed: the run keeps the facts in its `detail` (`still_sold`) and Pull history says them in the reader's language; the API's run has `still_sold`. A product with tracked stock is closed by stock 0, not taken off sale, and is not told.
- Scheduled change and flow: in the run's line, the channel's decision and the Site Log. In a channel's run line a product goes by its number, as every record there does.
- Undo of an assistant's change: in its decision.

## What does a delete say?
- The subscriptions that go on renewing the product, whether it was on sale before or not: no list shows it any more. Edit Product, the products list, the Catalog Manager, Variant Sets, the API (`warnings`) and the Workspace say it.
- A part of a bundle is refused by every delete, so a deleted product never goes on in a bundle. A card in the Workspace is refused as it is proposed (#24323); before, it could be pressed, failed, and said "Still sold in the bundle".
- Edit Product's delete lands on the products list when it came from a page that draws no panel warning.

## What was left?
- Emptying the Recycle Bin and the undo of an import say nothing: the first was told at the delete.
- A group's switch does not say which of its products stay on sale because another group lists them.

Tests: `tests/product_off_sale_other_doors_test.php`.

Related: docs/memory/commerce/product-off-sale-goes-on.md, docs/memory/commerce/product-group-status-switch.md, docs/memory/commerce/sales-watch.md, docs/memory/commerce/supplier-feed-sync.md
