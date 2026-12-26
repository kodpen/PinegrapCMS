---
name: product-view-on-shop
description: An attribute of use "view" on the shop: the control in a Catalog List and over a product page's gallery, the visit's choice, which picture wins beside a chosen colour and a dot (#21417)
module: product_view_shop
---

## What does a view do on the shop?
- A shopper switches how the products are seen (a lamp lit and unlit): each product's picture gives way to the one bound to the chosen option (`products_attributes_xref.image_name`). Two options are a switch, more a row of buttons.
- In a list with `view_list` = `switch` the control stands first in the tools row, only while at least half of the cards have a picture for an option other than the first. `hover` draws no control: a card shows the second option's picture while pointed at or holding the focus. `off` does nothing.
- On a product page, designed or classic, it stands over the gallery, or over the picture where there is none; not for a product (or set) with no picture by it. `view_product` alone decides, `view_list` does not count.
- A page opens with the first option in the attribute's order. The choice is kept in the session storage (`pg-product-view`), no cookie, and holds from page to page. An e-mail draws none.

## Which picture wins where two meet?
- On a card, the first of these: a dot pointed at (it shows the member's own picture), the `hover` picture, the view switched last that this product has a picture for, the picture the server drew (the first option's, else the product's own).
- `pg_catalog_choice.js` holds the image with `img.pgHeld` and gives it back with `img.pgRedraw()`; a third script that swaps a card's picture keeps to that.
- A set's card follows the member it shows: the one the colour filter chose, else the one whose picture the set has, else its first open member. A closed set or member gives no picture.
- On a product page the chosen member decides first, then the view: choosing blue while the light is on shows the blue lamp lit.
- A bound picture that is a slide of the gallery is brought to the front; one that is not takes the first slide's place.

## What can a design answer to?
- The list's root and `body` carry `data-pg-view-<name>="<option id>"`: `body[data-pg-view-light="14"]`. The name is in small ASCII letters, digits and hyphens (`pg_product_view_slugs()`); a name with none is its id, a clash adds the id.

## Where is the code?
- `includes/fn/product_view_shop.php`, required only where `pg_product_attribute_role_ids(PG_ATTRIBUTE_ROLE_VIEW)` finds one: the listing, the designed product page, `get_catalog_detail.php`, `designer_screen.php`.
- `assets/js/pg_product_view.js` (not bundled; raise its `?v=` with a change). It is not deferred, so a page opened with a choice shows no other picture first.
- The canvas draws the same control from `siteWords.product_view` (`_sdPlaceProductView()`), inert; over a list only when its product group holds such a product. It does not count the half.

## What does it cost?
- A shop without a view: the same markup, queries and files.
- 6 queries more for one card as for 24 (107 to 113), 24 cards 57 to 65 ms and 18.9 to 19.3 KB compressed; a product page 4 or 5 more. The script is 6 KB compressed (confirmed 1, 2026-12-26).

Tests: `tests/product_view_shop_test.php`.

Related: [[edit-product-attribute-kinds]], [[catalog-list-choice-by-kind]], [[product-choice-by-kind]]
