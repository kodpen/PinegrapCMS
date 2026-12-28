---
name: search-page-keywords-on-save
description: Saving a product group when a search results page covers a large shop: what the tag cloud rebuild costs, why an unchanged save still rebuilds, one membership row a product, which callers run in a loop
module: seo
---

## Why did every save of a product group take long, or fail, in a large shop?
- A search results page that also searches the shop keeps keyword rows (`tag_cloud_keywords`) and membership rows (`tag_cloud_keywords_xref`) for all it covers. A save of any group under it takes the page's rows down and builds them again, once for the group and once for its parent.
- Before (#21525), each keyword was held against every stored keyword of the shop in PHP, and each row had a statement of its own. With 25,000 products PHP's 30 second limit ended the save with a 500: the group was written, its attributes and the switch of what is under it were not.

## What does it cost now?
- A save on the screen, one page, three keywords a product (sandbox, 2026-12-26): 5,000 products 16 s to 0.6 s on MariaDB 10.11 and 24 s to 0.7 s on MySQL 8.0; 25,000 products from a 500 to about 1.4 s and 2 s. One rebuild alone at 25,000 took 118 s and 159 s without the limit.
- What is left is the database writing the rows, 500 to a statement (`pg_tag_cloud_insert_rows()`).
- The keyword rows, their order and their ids are those of the old code: compared after each of more than 10,000 random edits in 225 shops on both servers.

## Why does a save that changed nothing still rebuild?
- It mends what is stored wrong: rows an earlier version left out or left behind. A product's own save keeps its rows in step without it (`search-page-cloud-follows-group.md`).
- A skip would have to compare the rows the rebuild would leave with those stored, not ask whether the form changed.

## How often is a product a member of one page?
- Once, however often one save builds the page. Before, each build added all membership rows again (306,504 rows for 25,538 members in one trial). Repeats stored by earlier saves go with the page's next save.
- Nothing counts or removes them one at a time: the Tag Cloud widget reads `DISTINCT`, the classic region an OR list, the product screens, the import and the bulk edit ask whether there is one, and they are deleted by page or by product, never by group.

## Why is a page still built several times in one save?
- `get_product_groups_in_product_group_tree()` repeats what is under the last browse group for each variant set after it on the same level, and `pg_product_group_form_search_results_pages()` lists the page once for each repeat. With ten such sets a save under that group builds 11 times: 4 s at 25,000 products.
- The tree is left so on purpose: a keyword over 100 letters is cut when stored, so each build writes it again, and fewer builds would change its count in the cloud.

## Which callers run in a loop?
- Import, bulk edit, the API, publishing and the product screens never rebuild a page: they call `pg_tag_cloud_follow_products()` (`search-page-cloud-follows-group.md`).
- A paste, copies and a change of a group rebuild each page once at the end. Emptying the Recycle Bin rebuilds once for each deleted group (`pg_pb_delete_variant_set()`), about a second each at 25,000 products.

## What does the save of a page's own settings compare?
- `update_tag_cloud_keywords_for_search_results_page_type()` holds the new "Search products" and group against the page's stored row, so it runs before that row is written. A page without a row yet (Add Page, a copy, a type just changed to Search Results) counts as "Search products" off: on builds, off does nothing. Before (#22159) such a page wrote two PHP warnings; its rows were right.

Tests: `tests/search_page_keywords_on_save_test.php`.

Related: docs/memory/designer/tag-cloud-widget.md, docs/memory/commerce/recycled-product-pickers-tag-cloud.md, docs/memory/commerce/catalog-manager-hunt.md
