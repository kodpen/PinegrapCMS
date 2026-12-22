---
name: design-template-music-school-museum-features
description: Music, Private School and Museum 2.2.0: favourites, a school tour booked at a free time, place maps, sample events, museum prices from the catalog; why Architecture is unchanged
---

## What did Music 2.2.0 add?
- `features` has `commerce`, so Publish switches the shop on for the merch. The template is still offered without the shop.
- `favourites` page with the `wishlist` widget (needs the shop), a heart on each merch and gift card, `Favourites` and `Track Your Shipment` in the footer's For Fans column.
- The previous-price line on the product cards and the product page.
- `events` key: four sample dates in "Show Calendar" ([[design-template-events-key]]).

## What did Private School 2.2.0 add?
- `book_online` ("Book a School Tour"): the booking widget's starter, linked from the visit and apply pages' asides and the footer. The visit request form stays for a family no free time suits.
- `booking` key: School tour 45 minutes, Meeting with the admissions office 30 minutes, both free, Monday to Friday 09:00 to 16:00.
- The contact page's "How to get here" section (`#getting-here`): the search map block with the `school_places` list, then a card of directions per place. The footer's address links it.
- `place_entry` ("Add a Place", staff only) adds a place; with latitude and longitude it is on the map too.
- `events` key: "School Calendar" with four dates.

## What did Museum 2.2.0 add?
- The same map and staff form, on the **visit** page's "How to reach us" section (`#mz-getting-here`), not on the contact page: that is where getting there is told. The contact page links it.
- `events` key: "Museum Calendar" with four dates.
- The visit page's ticket cards and the support page's membership cards are catalog lists (`visit_tickets`, `support_memberships`) with a price from the shop and Add to cart. Before, the prices were typed on the page and stayed when the shop's price changed.
- With no ticket product they say to buy at the desk.

## How are the big figures written?
- Through `lang()` (`40,000`, `3,000 m²`), so a Turkish site reads `40.000` and `3.000 m²` (2.2.1 of School and Museum).

## Why is Architecture unchanged?
- The review found nothing missing: it has booking at a free time and no shop, and a studio's visitors need no place search.

## What to know when testing on a sandbox?
- A template's catalog is made with the shop off too when its `features` switch the shop on ([[design-template-feature-requirements]]).
- Sample events are made only while the site has no calendar event, sample services only while it has none.

## Which test covers it?
- `tests/design_template_music_school_museum_features_test.php`; the templates' own tests list the new pages and widgets.

Related: docs/memory/designer/design-template-music.md, docs/memory/designer/design-template-school.md, docs/memory/designer/design-template-museum.md
