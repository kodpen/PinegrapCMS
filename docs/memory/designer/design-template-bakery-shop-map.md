---
name: design-template-bakery-shop-map
description: Bakery template 1.3.0: the daily bake, counter tabs and whole cakes as shop listings with the reference price, a class place as a ticket, Favourites, a map of the bakery's places, sample events
module: designer
---

## Where do the bakes' prices come from?
- From the shop. `shop.php` makes a `catalog_listing` per kind (`bakes_<kind>` on the daily bake, `counter_<kind>` in the home's tabs) and `whole_cakes` on the cakes page. Each reads one product group, opens the product page and shows Add to cart, the price and the reference line (`__reference_label`, `__reference_price`). Why: a hand-drawn card keeps the old price when the shop's changes ([[design-template-widget-census]]).
- A listing reads one group, so each kind has its own: Breads, Pastries (`bk_pastries`), Cakes by the Slice (`bk_slices`), Tarts (`bk_tarts`), Celebration Cakes (`bk_cakes`), then boxes and classes.
- Without the shop the listings are left out; each section keeps its heading, words and links. The cake sizes show servings, no price: a cake order is priced by reply.
- What a bake is made without is in its product's description, as the listing has no badge field.

## How is a class place sold?
- Class products carry `'gives_tickets' => true`: a paid place is a ticket with a code for each person while Tickets is on. The class day is still agreed by message.

## Where are the Favourites?
- Page `favourites` (`wishlist` widget, not indexed, needs the shop). The footer and My Account link it only while the shop is on.

## How does the map work?
- The visit page's `#bky-places-map` holds the palette's Locations: Map of Places block over the `bakery_places` form list. The places are records of the Bakery Places form (`place_entry`, Add a Place, staff only); two samples come from `$bakery['places']`. The footer's address opens it.
- The search box carries `mb-2`: `pg_map.js` puts the "Near me" row straight under it and the two touched.
- The map itself is drawn once Site Settings › Features › Maps is on; until then the cards stand alone.

## What else did 1.3.0 change?
- `events`: four sample workshops, only while the site has no event ahead ([[design-template-events-key]]). `features`: calendars, commerce, forms, tickets, maps.
- No link to `track_shipment.php`: everything is collected at the counter.

## Which tests cover it?
- `design_template_bakery_shop_test.php` (listings, groups, tickets, favourites), `…_public_test.php` (sections, the map), `…_assembly_test.php` (features, counter tabs).

Related: [[design-template-bakery]], [[design-template-bakery-home]]
