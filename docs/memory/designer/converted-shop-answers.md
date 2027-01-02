---
name: converted-shop-answers
description: What a shop list or product page built from its classic page (classic_page) lists and answers: searches, mixed groups, missing items, old and group addresses; the trials, what still differs
module: catalog_classic_page, classic_catalog_pages, widgets_catalog
---

## What does the list hold?
- `pg_classic_page_list()` asks the classic page's own functions: `pg_catalog_browse_read()` while browsing (sub-groups and products in one order), `get_catalog_search_results()` with the 100 best for a search, in the page's group at every address; the search form keeps the group's address, to come back to it cleared.
- The widget still draws the cards, groups and products in two loops; `pg_classic_page_cards()` puts them in the one order. The sentence over a cut search and the page links under the layout are the classic ones.
- Another order, a filter, an offset or a maximum chosen in the editor or a sort chosen by the visitor gives the widget's own list again.
- The head of a later page (title, canonical) names it: `pg_catalog_browse_widget()`.

## Which addresses does it read?
- `<page id>_query` (older links, a product's keywords) is searched for, the page's search box on or not; `query`, the widget's own, wins over it. The RSS icon goes with either.

## What does a missing item answer?
- The classic words and status: 404 for an address that names nothing, 410 for an item switched off or a set without a variant on sale (`pg_classic_page_refused()`, `pg_classic_page_group_refused()` for the list). Before: 404 with the widget's message for all of them.
- `pg_sw_item_missing(true, 410)` keeps the address out of the head without asking a short link or the 404 log.
- Only where a visitor opens the converted page (`pg_converted_page()`); elsewhere the widget's message.
- On the page opened without a product the page's comments stand under the answer, with the review form; under a missing product neither page shows them (`get_page_content.php` decides).

## Which groups open on the product page?
- Any, as in classic, and before a product of the same address (`pg_classic_page_item()`); before, a browse group was a 404. One without a product shows its own words (`pg_classic_page_no_product()`).

## Which trials cover it?
- Content: products between the sub-groups by order, one with the order of a group; a group of 130 products and a sub-group; a group without a product; a set whose variants are off; a product switched off; a review.
- 1. A search that matches a group and a set with its variants, one that finds over 100, one at a group's address. 2. The mixed group, the long one's two pages. 3. A missing, a switched-off product and set, on both page types. 4. `/<list>?<page id>_query=word`. 5. A browse group with and without products, the top group, a set. 6. The product page alone.

## What still differs?
- With comments on, a group's address shows the RSS icon under the comments, classic above them: the move puts the icon behind the widget, which ends with the comments.
- A shop page on the stock layout keeps that layout's English words on a site in another language ("Found 3 items for"): the converter writes them as they stand in the file.
- Signed in, the review form names a person without a display name "Member", classic by the login name: the rule of every page in a visual design (`pg_comment_member_name()`).
- A layout that ends its group links with an anchor (`#catalog-top`) loses it.

Tests: `tests/catalog_classic_page_test.php`, `tests/classic_catalog_pages_test.php`.

Related: docs/memory/designer/converted-shop-pages.md, docs/memory/designer/legacy-converted-outside-flow.md, docs/memory/designer/legacy-converted-rss-icon.md
