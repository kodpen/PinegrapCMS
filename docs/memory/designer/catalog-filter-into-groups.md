---
name: catalog-filter-into-groups
description: The filter a visitor chose in a Catalog List (price, stock, attributes, sort) goes along in its links to groups; what stays behind, the stock box, the chip of an attribute the group lacks
module: widgets_catalog
---

## Which links carry the filter?
- A group card, the category tree, the breadcrumb (upwards and "Main Catalog") and the cross of the "Category" chip, which takes off the category alone. In "page" mode they carry it to the chosen page; a page that does not offer the filter ignores it, a classic Catalog page too.
- Not a `select` group or a product: they open the detail page, which has no filter. "Clear Filters" and "Clear all" are as they were.
- One place writes it: `pg_catalog_group_filter_query()` (the query string), `pg_catalog_group_link()` (onto `/shop/shoes` or `/?cat=shoes`).

## What goes along, and what does not?
- `sort` goes along from a page of groups alone too, which has no sort box ([[catalog-sort-box-without-products]]).
- `pmin`, `pmax`, `stock`, `pg_attr_<id>`, `sort`, written from the values the listing read and checked, never copied from the address: a filter the widget does not offer, markup and unknown parameters stay behind. Amounts go with a point and no thousands mark, which `pg_catalog_price_filter_amount()` reads in every language.
- `stock` only when the address has it: `stock=0` goes along where "In stock only" is on by default and the visitor took it off; the default itself is no choice.
- Not the page number, and not the search text: a search covers the whole tree already, and a group card found by its name would open on the products that carry the word, often none.
- Two Catalog Lists on one page: each writes the filters it offers itself.

## Can the "In stock only" box be taken off where it is on by default?
- Yes: `pg_catalog_stock_toggle_value()` asks for `stock=0` then. Before, the click dropped the parameter, and the default put the box on again.

## What does a visitor see in a group without the chosen attribute?
- The empty message, and the chip with the attribute's and option's own names ("Color: Mocha") whose cross takes it off. The names are read for the chip alone (`pg_catalog_filter_options_unnamed()`), from options a product on sale the visitor may open has; before, it read "Attribute: #10". A group card never leads there (`catalog-filter-group-cards.md`); the tree and the breadcrumb can.

## What do search engines get?
- The canonical link is the group's bare address, as for the filter's own links; the page's structured data has no filter in its addresses. An address with a query is not kept by the page cache.

Related: catalog-filter-group-cards.md, catalog-listing-system-widget.md, widget-default-parts-filter-chips.md
