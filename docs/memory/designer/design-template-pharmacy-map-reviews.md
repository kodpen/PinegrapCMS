---
name: design-template-pharmacy-map-reviews
description: Pharmacy template 2.1.0 (TR38): the Map of places block over the Pharmacy Places list on the getting here page, product reviews with stars, the features, no motion, the walk-in queue left out
---

## What did 2.1.0 add?
- Getting Here page (`location`), section `#rx-map` (search topics map, directions, branch): the palette's Map of places block drawn in PHP in `pages_public.php` (`data-pg-map*` attributes, search box `rx-map-q`), then the `pharmacy_places` form list (name and the way there). places.php reads the page's first form list ([[platform/place-list]]).
- The list reads the Pharmacy Places collection of the private `place_entry` page ("Add a Pharmacy Place" in the staff bar and the Staff Area): name, phone, address, opening hours, `latitude` / `longitude` (number kind), `getting_here`; field ids `rx-place-*`. One sample place (The Pharmacy) is written at Publish.
- Links to the map: "See the map" in the page's address section (`#rx-map`) and "How to get here" in the footer's Visit Us column (`{{page:location}}#rx-map`).
- The block's rules come from `locations-map` in `pg_design_template_user_styles()`, beside the pharmacy blocks.
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; widget `product_reviews` (newest, threaded, `max_depth` 1) in section `#rx-reviews` under `product_detail`, before the advice band. Only a buyer writes a review (`includes/fn/reviews.php`).
- `features`: `forms`, `maps`, `commerce` ([[design-template-features]]). Version 2.0.3 → 2.1.0; the first and fourth highlights name the map and the reviews.

## Why no fade-in on the map and the reviews?
- The template is still by design (a quiet sector, [[design-template-own-look]]); `test_pharmacy_assembly_template_search_and_look` refuses any `_fx`. The block is drawn without its fade; no new public page was added.

## Why is the walk-in queue not on the site?
- As for the clinic ([[design-template-clinic-places-map]]): `queue.php` needs `?place=<id>`, a template has no placeholder for a queue place and a fresh site has none, so any link would be dead. The PR names it under "Needs from the designer".

## Which tests cover it?
- `tests/design_template_pharmacy_assembly_test.php` (`test_pharmacy_assembly_map_and_reviews`, the product thread in the comment-thread list); the collection-forms test names `place_entry`.

Related: docs/memory/designer/design-template-pharmacy.md
