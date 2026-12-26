---
name: product-attribute-kinds-shop
description: What the shop's pages do in the plan product-attribute-kinds: selectors by kind on the product page, dots on a list's cards and filter, the view switch, what leaves the shop
priority: 6
---

## What does the product page draw?
- A shopper's choice is drawn by its attribute's kind: text as today, colour as dots, swatch as small pictures, buttons as buttons. The designed page (`_civ_expand_variant_attr_markers()` in `widgets_catalog.php`, script `pg_civ_variants.js`) and the classic one (`get_catalog_detail.php`, `software.init_product_attributes()`) both do; a widget's own `variant_render_style` wins where set.
- An option that no member of the set has with the options chosen before it on the page is struck through and cannot be chosen; its name says "Not available with {option}" ([[product-choice-by-kind]]). One that exists and is out of stock is treated as today.
- The chosen option's name stands beside the attribute's title ("Colour: Red") and is said to a screen reader when it changes.
- A product of use `quality` prints its options under the plain attributes as today; a colour or swatch quality prints its dot beside the word.

## What does a list show?
- A card of a product in a variant set draws up to five dots of the set's colour or swatch choice, then "+N". A dot is a link to that member; pointing at it shows that member's picture on the card.
- The filter (`pg_catalog_attribute_filters_html()`, the parameter `pg_attr_<id>`) draws an attribute's options by its kind. With a colour or swatch chosen, a card shows the picture, the price and the link of the member that has it, not the set's first.
- A `number` attribute filters by a range between its smallest and largest value, shown with the unit; a `yesno` one by one tick. A `view` attribute is never in the filter.

## What does a view do?
- In a list: where the attribute's `view_list` is `switch`, the list draws the attribute's title with a switch (two options) or a row of buttons (more), in its tools row. It is drawn only while at least half of the products on the page have a picture for an option other than the first.
- Choosing an option swaps each card's picture to the product's picture for it, with no request: both addresses are in the card, the second fetched when the control is first used. A product without one keeps its picture.
- `hover` draws no control: the card shows the second option's picture while it is pointed at or holds the focus.
- On the product page (`view_product` on): the control stands over the gallery and brings the bound picture to the front; it is not drawn for a product with no picture by that attribute.
- The first option in the attribute's order is what a page opens with. The visitor's choice is kept in the browser for the visit (session storage, no cookie) and holds from page to page.
- The list's root and the page's `body` carry `data-pg-view-<attribute name>="<option id>"`, so a design can answer it (a page that darkens when the light is on).

## What leaves the shop?
- The product data for search engines (`_pg_build_product_jsonld()` in `seo.php`) and the Google rows (`product_feeds.php`, `merchant_center.php`) send `color`, `size`, `material`, `pattern`, `gender`, `age_group` from the attribute whose meaning says so.
- A marketplace listing takes the meaning as the first match of a category's attribute, before the match by name (`mp_listing_variant_value()`).
- The API, the MCP tools and the Workspace's change kinds `product_attribute` and `variant_set` read and write every new field; the importers set a kind and a meaning only where the source says them.
- A picture's alt text goes out wherever its address does: the gallery, a list's card, the feeds, the product data.
- Option labels, units and alt texts are a site's texts: they are translated through Translations (`includes/translate/content.php`).

Related: docs/memory/plans/product-attribute-kinds.md, docs/memory/designer/catalog-filter-group-cards.md, docs/memory/commerce/product-attribute-several-goes-out.md
