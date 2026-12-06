---
name: design-template-store-pages
description: Online Store template 1.4.0 (store-2): home on the Online Store family (campaign hero, Home & Living as a pinned look), shop category links, motion, what stays still, tests
---

## What does the home show now?
- Opens on the Online Store: Campaign Hero (`store-campaign`): the `text-bg-primary` panel (badge, `h1`, lead, Shop Now to `{{page:shop}}`, See the Offers to Electronics, three promises) rises on load; the `aside` "This week's offers" fades in after, two offers each opening its category with its `{{product_group_image:<key>}}` in `pg-store-offer-pic`.
- Then the category tiles (rise), Electronics' grid, Home & Living as the look, Fashion's dark lookbook band (its words rise), Sports' strip, the blog, `google_reviews`, the promises (rise). Each widget listing fades in on a plain wrapper (`$listing_in`), since a widget's own tree is the widget's.

## Why is Home & Living a look and not a listing?
- The Online Store: Shop the Look (`store-look`) is filled from that category: its picture with three pins (lamp, mug, clock: the pieces in it), beside the same three with the catalog's dollar prices and "The whole look" $107.00. The plant pot is not in the picture, so it is not listed.
- The widget `home_living` and the `$card_list` builder are removed; the home still shows four categories in four layouts (grid, look, lookbook, strip).
- The pins sit where the family puts them for its own sample photo; `.ps-look .pg-store-pin-<n>` in the User Styles moves them onto the template's picture.
- The catalog's product pictures have no address a page can name (only a category's has, `{{product_group_image:}}`), so each piece's thumbnail is its icon in the `pg-store-thumb` box (`aria-hidden`).
- The buttons are Shop home & living and All Products: no page can put the three in the cart, so there is no "Add the whole look".

## Why is Bought Together not placed?
- `store-bundle` promises a set price the cart does not give, and a product page cannot name the products bought with the one it shows. It stays a palette block until a widget can fill it.

## What changed on the other pages?
- Shop: under the page header a `nav` of the four categories (icon box, name, what is in it; the description from md up), rising one after another; the catalog fades in.
- Product: the reviews and questions fade in; the promises rise. Cart: the promises under the cart, on the grey band. Help: the promises builder is shared, the cards are unchanged.
- Checkout and order stay still (form and receipt pages); their widgets are unchanged.

## Where do the block rules come from?
- `pg_design_template_user_styles(array('store-campaign', 'store-look'), $store_css)`: the family file's rules first, then the template's own.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-store&page=<key>&look=<look>&palette=<palette>&still=1`, reduced motion, dark by `data-bs-theme` on `<html>`, `pg_contrast.js` over `<main>`: home and help in coral, berry, deep-teal × modern-sharp, pill × light, dark at 1440 and 390 px: no text under its minimum, no sideways scroll, no PHP message, no script error. Shop, product, cart and checkout answer 404 in the preview.

## Which tests cover it?
- `test_design_template_store_pages_on_the_store_blocks` in `tests/design_template_store_test.php`: version, motion kept by `pg_fx_normalize()`, one `h1`, every `pg-store-` class's rule shipped, widgets on their pages, a still checkout, two offers with pictures and category links, hidden pins equal to numbers and each placed, prices equal to the catalog and the total their sum. `test_design_template_store_follows_the_theme` checks the family's rules are read, not copied.

Related: docs/memory/designer/designer-blocks-store.md, docs/memory/designer/design-template-store-theme.md
