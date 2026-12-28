---
name: catalog-list-choice-by-kind
description: The designed Catalog List draws a variant set's colour or swatch as dots on its card and in the filter, and a card follows the chosen colour: its member's picture, price and link (#21319)
module: catalog_list_choice
---

## Which dots does a card of a Catalog List draw?
- Up to five of the set's first colour or swatch choice with two options or more among its members, then "+N". A dot is a link to the member that has the option; pointing at it, or giving it the focus, shows that member's picture on the card.
- A product's own card marks its own option (`aria-checked`), always among the five, and its other dots lead to the member that shares most of its other options. A set's card marks none until the filter picks a member.
- A member that is switched off, in the Recycle Bin or closed to the visitor is no dot, no picture, no price and is not in "+N" (`pg_catalog_closed_products()`, `pg_catalog_group_closed()`; tried on a set listed by a private page only, confirmed 1, 2026-12-26).

## Where do they stand in a card of any design?
- After the element with the name (`short_description`, `name`), out of headings, links and a flex row; without one, after the picture's frame (`pg_catalog_choice_place()`).
- None on a card that does not draw its picture, in a table or a list row, in a card that is one link, or for a list without a product page.

## What does the filter do with a colour?
- `pg_catalog_attribute_filters_html()` draws an attribute of the kind colour, swatch or button as one radio group of links, "All" first, whatever "Attribute filter style" says; text stays a list; a number and a yes or no: [[catalog-list-number-yesno-filter]]. An option without its colour or picture is a button with its label. A `view` is never in the filter.
- With a colour or swatch chosen, a set's card shows the first member, in the set's order, that meets all the filters: its picture, link and price. The price goes through the list's own reading (offers, currency, tax note); `__variant_count` still counts every match.

## Where is the code?
- `includes/fn/catalog_list_choice.php`, required by the listing, never by `functions.php`: the general load has no room. A card is drawn with a mark that `pg_catalog_choice_draw()` fills at the end, so a page's dots are read together.
- `assets/js/pg_catalog_choice.js` (not bundled; raise its `?v=` with a change): the picture under a dot, one tab stop a group, arrows, Home, End, Space. Without it every option is a plain link.
- While a dot shows its picture the image is held (`img.pgHeld`); a view of the shop then leaves it ([[product-view-on-shop]]).
- The filter's canvas twin is `_sdCatalogChoiceFilterHtml()` in `style_designer.src.js`, byte for byte. The canvas draws no dots on its sample cards.

## What does it cost?
- A shop whose attributes are all lists: the same HTML and the same queries as before.
- 9 or 10 queries more, for one card as for 48 (88 to 98; 93 to 104 with a colour chosen). 48 sets: 79 to 93 ms, 17.0 to 19.2 KB compressed (confirmed 1, 2026-12-26).

Tests: `tests/catalog_list_choice_test.php`, `tests/catalog_listing_closed_blocks_test.php`.

Related: [[product-choice-by-kind]], [[catalog-filter-group-cards]], [[catalog-listing-open-blocks]]
