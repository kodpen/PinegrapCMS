---
name: design-template-hotel-gift-cards-map
description: Hotel template 2.1.0 (TR32): two gift card products, reviews with stars on a voucher's page, the Map of places over the Hotel Places list on the getting-here page, its features
---

## What did 2.1.0 add?
- `$vouchers` (parts.php): `gift100` and `gift250` carry `'gift_card' => true` and are now "Gift Card" and "Gift Card for a Stay"; shop.php gives them the gift card e-mail (`'gift_card'` subject and body, `^^code^^`, `^^amount^^`, the currency sign as a character). The spa day, the dinner and the two nights stay vouchers sent by hand.
- 2.1.3: a voucher's card on the vouchers page carries the reference price line (`__reference_label`, `__reference_price` in a `pg-hide-if-empty` div) under its price, drawn only while an offer lowers it.
- 2.1.4: the room page's title is "The room"; "Room" alone is a meeting room in the Turkish pack ("Salon").
- The catalog's Details line, the vouchers page's third step and the order receipt's Next Step box say when each kind arrives.
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`, no `email_page`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, shop only) in a section `#ht-reviews` right under `product_detail`, fading in (`_fx` fade on view). Same shape as the restaurant's ([[design-template-restaurant-gift-cards-map]]).
- Footer, For Guests column: "Gift Cards" to `{{page:vouchers}}` only with the shop ([[design-template-shop-answer]]) (`$shop_on`), so a site without the shop has no dead link. The header still links no shop page.
- `features`: `forms`, `commerce`, `maps` ([[design-template-features]]). Version 2.0.3 → 2.1.0, a fifth highlight.

## How does the getting-here page show the map?
- The `location` page (Getting Here), section "On the Map" (search anchor `ht-map`) between the address and How to Get Here: the Map of places block drawn in PHP (pages_public.php, `data-pg-map*` attributes, search box `ht-map-q`, fade-in), then the `hotel_places` form list. places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Hotel Places collection of the private `place_entry` page ("Add a Place" in the staff bar and the staff page's shortcuts): name, phone, address, hours, `latitude` / `longitude` (number kind), `getting_here`; one sample place (the hotel, its address and the reception's hours) written at Publish.
- The block's rules come from `pg_design_template_user_styles(array('hotel-room', 'hotel-stay', 'locations-map'), …)`. Field ids `ht-place-*`.
- No booking widget: the hotel sells a range of nights, so the booking request form stays the way to ask for a room (plan rule, [[booking-templates]]).

## Which tests cover it?
- `tests/design_template_hotel_refresh_test.php` (features, gift cards, reviews, map); the page lists of the hotel, hotel account and collection-forms tests name `place_entry`; the public test allows `hotel_places`; the assembly test counts the `product_reviews` thread and five highlights; the shared-parts test allows only the footer's shop-guarded Gift Cards link.
