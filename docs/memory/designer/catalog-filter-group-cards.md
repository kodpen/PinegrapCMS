---
name: catalog-filter-group-cards
description: Which group cards a Catalog List keeps while the price, stock or attribute filter is on: only a group with a matching product in its tree; the card's range and count, search and filter together
module: widgets_catalog
---

## Which group cards stay in a Catalog List while a filter is on?
- Only a group with at least one product that meets all the filters in force (price range, "In stock only", attributes), anywhere in the tree under it. A product deep down keeps the card of the group above it.
- The condition is the one the product list below the cards asks, so a card never leads to a page that is empty under the same filter, and a card left out holds no match. In a market and for a member both compare the price that visitor is charged (`commerce/market-price-designed-pages.md`).
- "In stock only" that is on by the widget's own setting counts as a filter in force too: the list after the click has it as well.

## What do the card's price range and product count say then?
- Those of the matching products only. Donations stay out of the range but keep the card, as the product list shows them.
- With a colour or swatch chosen, a variant set's card shows the price of the one member it draws ([[catalog-list-choice-by-kind]]); the count stays that of all matches.

## What if a text is searched as well?
- Both hold: the group's own name, description or address carries the text, and the group holds a product that meets the filters. A search alone asks the group's own words only.

## What is left when nothing matches?
- No card and no product: the ordinary empty message, `no_items` and a result count of 0, with the filter chips and "Clear Filters" above it.

## What is not narrowed?
- The category tree (`group_tree`), the breadcrumb and the group the visitor stands in: they are the way around the shop.
- The classic Catalog page has no such filter beside group cards, and the API has no route that lists group cards under one.

## Does the filter follow the visitor into a card?
- Yes: the card's address carries it, so the group shows the products the card counted (`catalog-filter-into-groups.md`).

## What does it cost?
- One query for all cards, the one that reads their price ranges anyway: 18 to 52 ms on MariaDB 10.11 and 9 to 38 ms on MySQL 8.0 with 10,000 products in 500 groups.

## What did it look like before?
- `?pmin=1&pmax=2` listed every child group with its full range (299.95) and never said "No products found." (#20316).

Related: catalog-filter-into-groups.md, catalog-listing-system-widget.md, catalog-listing-subtree-sort.md
