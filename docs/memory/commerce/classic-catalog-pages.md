---
name: classic-catalog-pages
description: How the classic Catalog page (get_catalog.php) shows a group with thousands of products: 120 a page with links; order, address, title and canonical of a later page (#19914)
module: classic_catalog_pages
---

## How does a classic Catalog page show a group with thousands of products?
- In pages of 120 items (`PG_CATALOG_BROWSE_PER_PAGE`), product groups and products counted together. 120 fills whole rows of 2, 3, 4, 5, 6 and 8 columns. A group with 120 items or fewer has no page links and looks as before.
- Every item stays reachable: the pages are linked under the items with plain links. It is not a cut like the search's best 100 ([[classic-catalog-search-limit]]).
- Both layouts and the head's ItemList ask `pg_catalog_browse_read()` (`includes/fn/classic_catalog_pages.php`).
- Symptom before: every product was read, sorted and printed at once; 50,000 products were an error 500 at a `memory_limit` of 128M. Now a page takes under a second there (#19914).

## In what order?
- Position first, then name. A group of one page is sorted by `pg_catalog_browse_sort()` in the page language's order.
- A larger group is sorted by the database, as the designed widget does: it sends the page's keys only (`pg_catalog_browse_keys()`), then the wide columns are read for those. Letters follow `utf8mb4_unicode_ci`, so Ç stands among C. Type and id break a tie, so no item is on two pages or on none.
- The names of the two tables are converted to one character set first: a UNION of columns with different collations fails on an older site.

## What is a later page's address, title and list data?
- `?page_number=2` on the group's own address; the first page has no number. A number past the end shows the last page, and the canonical address names that page.
- The title ends in "Page 2 of 417" in the visitor's language; the ItemList holds the products of the page shown.
- A refused group (`$pg_item_gone`) and a switched-off shop get neither page number nor canonical of a later page.
- Only a page with its own `<system></system>` region gets them (`get_page_content.php`): a designed Catalog widget pages by its own number of items.
- A search has no pages: its form leaves `page_number` out, and the address, title and canonical do not name one.

## What does a custom layout get?
- `$items` holds the page's items, `$number_of_items` the whole group's total. The links are printed below the layout, not by it, so a site's own layout file needs no change.

## Does the page cache keep the pages apart?
- Yes: it keeps no address with a query string, so only the first page can be kept.

## How do the links look?
- The markup and classes of the form list view (`software_pagination`), which the system themes style. A theme of a site's own may have no rule for them: a space and word spacing keep the numbers apart.

Related: docs/memory/commerce/classic-catalog-search-limit.md, docs/memory/data/catalog-search-large-shop.md, docs/memory/designer/widget-list-paging-catalog-search.md
