---
name: design-template-zoo-features
description: Zoo template 1.2.0: a map of the way here on the Park Map page, tickets and memberships listed by the shop instead of hand-drawn cards, sample calendar events, the reference price line
---

## What did 1.2.0 add?
- Map: the `map` page's section "Find the zoo on the map" (`#zoo-places`, after Getting here) draws the Map of Places block (`$places_block` in `pages_public.php`) over the `zoo_places` form list. It stands there, not on the contact page, as that page tells the way here and every address of the site links it.
- The places are the Zoo Places collection of the private page `place_entry` ("Add a Place", in the staff bar and the staff area; widget `place_form`). Three samples from `$zoo_places` in `parts.php`: the gate, the bus stop, the car and coach park.
- The block's search box carries `mb-2`: `pg_map.js` puts the "Near me" row straight under it and the two touched.
- `events` key: four events in the calendar "Zoo Calendar" ([[design-template-events-key]]). They take no reservation, as the key has none; the staff switch it on in the event.
- `features` gained `maps`.

## Who draws the tickets and memberships now?
- The shop: `day_tickets` on `tickets` and `year_memberships` on `memberships` (`shop.php`), the same group and card as the buy tickets page, so the price is the product's own. Before, both pages drew cards from the price table and kept the sample price when the shop's changed.
- The "Most chosen" mark on the family membership went: a listing has no featured flag to bind.
- Without the shop the two listings are not made and the pages keep a sentence on whom a ticket or a membership is for. They say no price then.
- The adopt page's three levels show the price of one named adoption each, from the shop ([[design-template-prices-beside-text]]).

## What does a shop card print under its price?
- The reference price line ([[design-template-shop-reference-track]]), in all four groups.
- No link to the guest parcel lookup: nothing the zoo sells is shipped.

## What about a site that already has a group of the same name?
- `_pg_tpl_catalog()` takes a "Memberships" or "Tickets" group the site has and adds nothing to it, so the page lists that group's products. The classic sample site has a Memberships group with one product.

## What is the address of the Today page?
- `today-at-the-zoo` (Turkish `hayvanat-bahcesinde-bugun`), a key of its own: `lang('today')` is the panel's word and gave `/bug%C3%BCn`. A page name's key must translate to plain letters.

## How are the figures written?
- A figure with a thousands mark is translated (`lang('35,000')`, Turkish `35.000`): with the comma a Turkish reader takes it for thirty-five.

## Which tests cover it?
- `design_template_zoo_public_test.php` (`test_zoo_public_map_of_places`, no price written by hand), `…_shop_test.php` (the listings, the reference tokens), `…_events_test.php` (the samples), `…_account_test.php` (the place page).

Related: docs/memory/designer/design-template-zoo.md, docs/memory/designer/design-template-zoo-refresh.md, docs/memory/designer/designer-blocks-map.md
