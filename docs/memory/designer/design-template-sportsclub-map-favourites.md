---
name: design-template-sportsclub-map-favourites
description: Sports Club template 2.2.0: the map on the ground page, Favourites in the kit shop, match days as a notification, sample calendar events, the footer's kit shop and parcel links
module: designer
---

## What did 2.2.0 add?
- Map: the ground page's section `#sp-map`, the Map of places block and the `club_places` list over the Club Places collection of the staff page `place_entry`; samples (`$map_places`): the ground and the clubhouse car park. The footer's address and the contact page lead there.
- Favourites: page `favourites` (`wishlist`, starter), the heart (`$sh_heart`, `shop.php`) on the kit cards only; season tickets and memberships have none. My Account links it while the shop is on.
- Match days: the Notify Me block on the newsletter page (`#sp-notify`), in the club's words; the club writes and sends each notification from the control panel.
- `events` key ([[design-template-events-key]]) "Club Calendar", four events; the quiz falls on a first Friday, as the club events page says.
- Every product card prints the reference price line ([[design-template-shop-reference-track]]).
- `features`: forms, commerce, calendars, tickets, maps, site_push.

## What does the footer link with the shop on?
- Club Kit, Favourites and Track Your Shipment (`track_shipment.php`), in The Club column, only with the shop ([[design-template-shop-answer]]). Before 2.2.0 nothing on the site led to the kit shop; Season Tickets and Membership are linked from it.

## What was tried?
- Sandbox, Turkish: a guest's heart on a shirt and the shirt on Favourites; the map after consent with two markers; the Notify Me block's blocked state (a headless browser refuses the permission); the pages at 1440 and 390 px, light and dark, three palettes in both looks.

## Which tests cover it?
- `tests/design_template_sportsclub_assembly_test.php` (`…_ground_map`, `…_favourites_and_reference_price`, `…_match_day_notifications`, `…_calendar_events`); the footer by the shop switch in `tests/design_template_sportsclub_test.php`.

Related: docs/memory/designer/design-template-sportsclub.md, docs/memory/designer/design-template-sportsclub-refresh.md
