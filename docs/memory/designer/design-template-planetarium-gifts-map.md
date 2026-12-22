---
name: design-template-planetarium-gifts-map
description: Planetarium template 1.2.0: ticket and membership listings with the reference price, Gifts to the Observatory as donations, a map of places on the visit page, sample sky events
module: designer
---

## Where do the ticket and membership prices come from?
- From the shop: `ticket_prices` on the tickets page and `membership_levels` on the memberships page are listings of the Tickets and Memberships groups with the reference line (`__reference_label`, `__reference_price`). The hand-drawn cards are gone, as they kept an old price ([[design-template-widget-census]]). Without the shop the page keeps its heading and lead words.

## What are the Gifts to the Observatory?
- Two products (`PLM-GIFT-`, `'donation' => true`) from `$observatory_gifts` in their own group, listed by `gift_catalog` on the buy tickets page (`#plm-shop-gifts`). The giver types the amount in the cart; the product's price is only the suggestion.
- The footer's Give to the Observatory is written only while the shop is on.

## How does the map work?
- The visit page's `#plm-places-map` holds the palette's Locations: Map of Places block over the `planetarium_places` form list. The places are records of the Planetarium Places form (`place_entry`, Add a Place, staff only); two samples come from `$planetarium['places']`. The footer's address opens it.
- The search box carries `mb-2`: `pg_map.js` puts the "Near me" row straight under it and the two touched.
- The map is drawn once Site Settings › Features › Maps is on; until then the cards stand alone.

## What else did 1.2.0 change?
- `events`: four sample sky events, only while the site has no event ahead ([[design-template-events-key]]). `features`: forms, commerce, calendars, tickets, maps.
- No link to `track_shipment.php`: nothing is shipped.

## Why does the staff photo carry 64 x 64?
- `$optional_image()` takes a last argument `$size` for a round photo, which has no ratio frame: without a width and a height an uploaded photo was drawn at its file's size and pushed the name out of the card (#17766).

## Which tests cover it?
- `design_template_planetarium_refresh_test.php` (map, features), `…_public_test.php` and `…_shop_test.php` (listings, gifts).

Related: [[design-template-planetarium]], [[design-template-planetarium-refresh]]
