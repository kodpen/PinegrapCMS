---
name: design-template-events-map-news
description: Events template 2.2.0: the venue map over the Venue Places list, programme news as a notification, sample calendar events, the passes as the shop's cards and their "Most chosen" mark (2.2.1)
---

## What did 2.2.0 add?
- Venue page, section "Venue Map" (`#venue-map`): the Map of places block drawn in PHP (`$map_block` in `pages_public.php`, search box `ev-map-q`), then the `venue_places` form list, the page's first form list, which the map reads ([[design-template-law-offices-map]]).
- The list reads the Venue Places collection of the private `place_entry` page ("Add a Venue Place" in the staff bar and the staff area; fields `ev-place-*`). Two samples: the congress centre and the metro station.
- Newsletter page: the Notify Me block (`#notify`, [[visitor-push-block]]) for programme news; the footer's "Notifications" link.
- `events` key ([[design-template-events-key]]): "Conference Calendar" with four events 5, 12, 19 and 26 days after publishing.
- `features`: forms, commerce, calendars, tickets, maps, site_push. The events capability (`pg_site_capability_template()`) takes `maps` and `site_push` only with a page that has the block: the venue and newsletter pages are not among its pages. Without that rule a site adding events also switched both on (#17419); the same rule took `maps` off the booking, listings and rentals capabilities, which have no map.

## How are the passes drawn?
- Once, by the shop: `ticket_passes` (`catalog_listing` of the Tickets group) holds the pass cards: name, what it includes (the product's description), price with the reference price line, Add to cart, "Register with this pass". The hand-drawn cards beside it are gone; the template left the widget map test's list ([[design-template-widget-map-test]]).
- "Register with this pass" is a typed address with a token: `{{page:registration}}?pass=^^__short_description^^%%url%%`. The catalog listing fills a token inside an `href`; `__page_link` works only in form lists. The `url` filter keeps "Conference + Workshop" whole.
- Under it a band for invoices and teams links the registration form and the contact page; it stands without the shop.
- "Most chosen" (2.2.1) stands on the featured pass's card, beside the icon so the other lines do not move: a badge shown when `catalog_item_is_featured` ([[catalog-listing-system-widget]]). The sample shop features the Conference Pass; the mark follows "Featured" of the product in the Tickets group, on several passes or on none.

## Which tests cover it?
- `test_events_venue_map_news_and_sample_events` (`tests/design_template_events_assembly_test.php`), `test_events_most_chosen_mark_follows_the_featured_pass` and `test_events_tickets_catalog_and_shop_pages` (`tests/design_template_events_test.php`).

Related: docs/memory/designer/design-template-events.md, docs/memory/designer/design-template-events-refresh.md
