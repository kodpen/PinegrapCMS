---
name: design-template-restaurant-gift-cards-map
description: Restaurant template 1.1.0 (TR18): two gift card products, reviews with stars on a voucher's page, the Map of places over the Restaurant Places list on the getting-here page, its features
---

## What did 1.1.0 add?
- `$vouchers` (parts.php): `gift50` and `gift100` carry `'gift_card' => true` and are now "Gift Card" and "Gift Card for Dinner"; shop.php gives them the gift card e-mail (`'gift_card'` subject and body, `^^code^^`, `^^amount^^`, the currency sign as a character). The tasting menu and the cooking class stay vouchers sent by hand ([[design-templates-catalog-and-look]]).
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`, no `email_page`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, shop only) in a section `#rt-reviews` right under `product_detail`, fading in (`_fx` fade on view). Same shape as the market's ([[design-template-market-reviews-favourites]]).
- Footer, For Guests column: "Gift Cards" to `{{page:vouchers}}` only with the shop ([[design-template-shop-answer]]) (`$shop_on`), so a site without the shop has no dead link. The header still links no shop page.
- `features`: `forms`, `commerce`, `maps`, and `calendars` since 2.1.0 ([[design-template-features]]). Version 1.0.3 → 1.1.0, a fifth highlight.

## How does the getting-here page show the map?
- The `location` page (Getting Here), section "On the Map" (search anchor `rt-map`) between the address and the ways there: the Map of places block drawn in PHP (pages_public.php, `data-pg-map*` attributes, search box `rt-map-q`, fade-in), then the `restaurant_places` form list. places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Restaurant Places collection of the private `place_entry` page ("Add a Place" in the staff bar and the staff page's shortcuts): name, phone, address, hours, `latitude` / `longitude` (number kind), `getting_here`; one sample place (the restaurant, its address and opening hours on one line, `$hours_line`) written at Publish.
- The block's rules come from `pg_design_template_user_styles(array('locations-map'), …)`. Same pattern as the Salon and Law maps; field ids `rt-place-*`.
- The getting-here page is the trade's contact page: the footer and the contact page already link it.

## Which tests cover it?
- `tests/design_template_restaurant_refresh_test.php` (features, gift cards, reviews, map); the page lists of the restaurant, restaurant account and collection-forms tests name `place_entry`; the assembly test counts five comments widgets and five highlights.
