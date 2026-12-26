---
name: search-page-cloud-follows-group
description: A search page's tag cloud holds only what its product group covers, and a product saved into or out of a covered group enters or leaves it at once
module: seo, tag_cloud_products
---

## What does the tag cloud of a search page with product search hold?
- What the page's product group covers (`pg_tag_cloud_groups()`, `includes/fn/seo.php`): the products of the browse groups reached from it through browse groups, and the keywords of the variant sets listed there.
- A page set to a variant set: the set's own keywords and its products. The page settings do not offer a set; a page gets one when its group is made a variant set on Edit Product Group.
- A page whose group is gone: nothing, also when groups are still stored under the deleted one. No group chosen (0) is the whole shop.
- A list that is empty makes no read. Before (#21565) both reads dropped their condition then, and every product of the shop came in. The Tag Cloud widget over a Search Results widget asks the same function.

## How does a product enter and leave the cloud?
- `pg_tag_cloud_follow_products($ids)` (`includes/fn/tag_cloud_products.php`), called after the write by every door that writes a product's groups, keywords or status. It reads the stored rows, walks up from the product's groups, and writes only the difference for those products: no rebuild of a page.
- A door that changes many products calls it once with all ids (500 to a read); a shop without such a page is one read. A new door calls it too: `tests/tag_cloud_follows_group_test.php` lists the doors.
- A change of a group itself (its parent, kind, keywords, a delete, a paste of groups) still builds the pages again (`search-page-keywords-on-save.md`).
- Before (#21566) a product that was in no cloud did not enter one with its own save, and one taken out of all covered groups stayed.
- A product in the Recycle Bin keeps its rows; the cloud leaves them out where it reads them (`recycled-product-pickers-tag-cloud.md`).

## Do rows that were wrong before mend themselves?
- A product's rows with its next save; a page's with the next save of a product group it covers, a set's own save included.
- A page whose group is gone: with the next save of any product.

## What does it cost?
- 20,000 products, 2,000 groups, one page over all (sandbox, 2026-12-26): a product's save as before; an import of 1,000 changed rows 2.1 s to 2.4 s on MariaDB 10.11, 3.9 s to 4.1 s on MySQL 8.0.
- The rows are those of a full build: 1,600 random edits on both servers, compared whole. One difference: a build writes a keyword over 100 letters again each time, a product's save leaves it once.

## What reads clean, and what does not?
- The search results hold what they find against lists of ids, so an empty list finds nothing: a page whose group is gone finds nothing. The other readers of "the groups under this one" always have the group itself in the list.
- A search page set to a variant set finds only the variants that also stand in a browse group: the results list a set, not its variants, and leave out the page's own group.
- A page's settings saved again with such a group, or with one that is gone, store "all product groups", as the list does not offer the stored one.
- A new variant set's own keywords come into the cloud only with the next save of a product group.

Related: docs/memory/commerce/search-page-keywords-on-save.md, docs/memory/designer/tag-cloud-widget.md, docs/memory/commerce/recycled-product-pickers-tag-cloud.md
