---
name: design-template-photo-wedding-map
description: Photo and Wedding templates 2.2.0: the map on the contact page and its staff form, Photo's deposits from the shop, reference price; why Forum's site push and ad zone wait
---

## Where is the map?
- Contact page of both, section "Getting Here" (`#getting-here`, a search section): the Map of places block drawn by `$map_block()` in `standard.php` (search box `ph-map-q` / `wd-map-q`), then the form list the block reads, the page's only one: `studio_places` / `venue_places`, in the order the places were added.
- Linked from the contact details ("How to get here"), the footer's address and, in Wedding, the venue page's estate band.
- `features` gained `maps`; the block's rules ship by `locations-map` in the User Styles. The map asks for the cookie consent first ([[designer-blocks-map]]).

## Where do the places come from?
- Records of the private `place_entry` page ("Add a Place", staff bar and staff area, field ids `ph-place-*` / `wd-place-*`). Samples are `$map_places` in `parts.php`: the studio and a car park; the estate and the guest shuttle stop.

## How are Photo's deposits shown?
- By the shop: `deposit_list` (`catalog_listing` of the group `deposits`) under the price table on `packages`: name, price, link to the product. No Add to cart: a deposit is paid once the studio confirms the date.
- The table's hand-typed deposit column is gone, and Photo left the widget map test's list ([[design-template-widget-map-test]]).
- `deposits` is a group inside `sessions` holding the same products, found again by SKU; the vouchers page still lists `sessions`. Without the shop the page keeps the sentence about the deposit. The FAQ shows the lowest one from the shop ([[design-template-prices-beside-text]]).

## What about the reference price and the parcel link?
- Every product card of both templates has the reference price line under its price, left out when empty ([[design-template-shop-reference-track]]).
- The guest parcel lookup is not linked: nothing they sell is shipped.

## What did Construction and Forum get?
- Construction: nothing. It has no shop, no product card and no calendar, and its review line has no candidate.
- Forum: not yet. Its site push and ad zone put `site_push` and `ads` into the template's `features`, and `pg_site_capability_template()` hands every feature to the forum capability. It needs the rule that leaves a switch behind when its part is on no page of the capability (#17419 adds it for `maps` and `site_push`, not for `ads`).

## Which tests cover it?
- `tests/design_template_photo_wedding_map_test.php`; `test_photo_shop_deposits_are_listed` in `tests/design_template_photo_shop_test.php`.

Related: docs/memory/designer/design-template-photo.md, docs/memory/designer/design-template-wedding.md, docs/memory/designer/design-template-widget-map.md
