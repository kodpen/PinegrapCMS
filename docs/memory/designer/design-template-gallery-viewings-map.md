---
name: design-template-gallery-viewings-map
description: Art Gallery template 1.4.0 (TF12): private viewings booked online, the map of places on the visit page, gift cards in the shop, sample calendar events, the parcel lookup link
---

## What did 1.4.0 add?
- `book_online` (public, "Private Viewings Online", `requests.php`): widget `booking_slots` (starter) beside "Rather ask first?" (the viewing request) and the opening hours. Linked from the request's side column and the footer's For Collectors column. The request stays for evenings, Sundays, larger parties and one exhibition ([[booking-templates]]).
- `booking` key: three free services, hours equal to `$opening_hours` (Tuesday to Friday 11:00 to 19:00, Saturday to 18:00).
- `events` key: calendar "Exhibition Events" with a tour, an artist talk, an opening night and a drawing evening 3 to 24 days after Publish ([[design-template-events-key]]). A description names no weekday: the day is counted from the day of publishing.
- Visit page, section "Map of Places" (`#gl-places-map`): the Map of places block over the Gallery Places collection (`place_entry`, "Add a Place" in the staff bar and shortcuts; two sample places). The footer's address opens it. "Open in maps" stays: it works without the map being on.
- Gift Cards range (`gift_cards`, `GL-GIFTCARDS-1` and `-2`, made with `'gift_card'`, not shipped) in `$shop_ranges`, so the shop's range links show it.
- Footer, only with the shop ([[design-template-shop-answer]]): Gift Cards, Favourites, Track Your Shipment (`track_shipment.php`).
- `features` gains `maps`.

## What was left out?
- The reference price line: the template has no product card of its own, the shop page uses the editor's layout.

## What did 1.4.1 correct (#17763)?
- A past exhibition's page shows neither "You are invited" nor the Book a Private Viewing button of its box (`$not_past`, `show_if` on `status`): the viewing form offers only the exhibitions now on or coming (`$exhibition_choices`). The opening line and Plan Your Visit stay.
- Turkish: a viewing is "özel gösterim", never "gezme" (the Real Estate word), so the texts have their own keys: My Private Viewings, Number of people, "Pick the kind of private viewing…". Tests: `test_gallery_turkish_words_of_viewings_and_artists`, `test_gallery_exhibitions_past_page_invites_nobody`.

## Which tests cover it?
- `tests/design_template_gallery_assembly_test.php` (map, events, viewings), `…_shop_test.php` (gift cards), `…_cards_test.php` (footer links), `tests/booking_templates_test.php`.

Related: docs/memory/designer/design-template-gallery.md, docs/memory/designer/design-template-refresh-rules.md
