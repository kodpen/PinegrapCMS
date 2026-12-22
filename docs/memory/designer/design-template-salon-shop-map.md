---
name: design-template-salon-shop-map
description: Salon template 1.3.0 (TR1): gift cards sold with the shop on the services page, the Map of places block over the Salon Places list on the contact page, its features, why the walk-in queue is left out
---

## What did 1.3.0 add?
- `shop.php` (all `requires => ecommerce`): the Gift Cards group (two gift card products, `SALON-GIFT-50`, `SALON-GIFT-100`), the `gift_cards` catalog listing as a whole section of the services page (`#gift-cards`), `cart_link` in the account bar, and the product, cart, checkout, order and order receipt e-mail pages.
- No other part links a shop page, so a site without the shop has no dead link; the test checks it.
- 1.5.0: a card's price has the reference price line under it ([[design-template-shop-reference-track]]).
- `features`: `forms`, `commerce`, `maps`; Publish switches on those that are off ([[design-template-features]]).

## How does the contact page show the salon on a map?
- Section "Getting Here" (search anchor `getting-here`): the Map of places block drawn in PHP with the palette block's structure and `data-pg-map*` attributes, then the `salon_places` form list (each place's name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Salon Places collection of the private `place_entry` page (staff bar "Add a Salon Place"): name, phone, address, hours, `latitude` and `longitude` (number kind), `getting_here`; one sample place written at Publish.
- The block's rules come from `pg_design_template_user_styles(array('locations-map'), …)`.
- Tiles load only after marketing consent with the cookie notice on ([[designer-blocks-map]]): the sandbox showed the card and "Show the map".

## Why is the walk-in queue not on the site?
- `queue.php` needs a place id (`?place=<id>`); a template has no placeholder for one and a fresh site has no place, so any link would be dead. The PR (#13367) names it under "Needs from the designer": a `{{queue_place}}` placeholder or a place made at Publish.

## Which tests cover it?
- `tests/design_template_salon_test.php` (`test_salon_gift_cards`, `test_salon_places_map`), `tests/design_template_product_kind_test.php` (the card columns).
