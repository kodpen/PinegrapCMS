---
name: design-template-skiresort-shop-booking
description: Ski Resort template 1.2.2: private lessons booked online, gift cards, the map of places on the contact page, passes and rental prices drawn by the shop's listing, a picture per rental product
---

## What did 1.2.0 add?
- `book_online` (public, "Private Lessons Online", `lessons.php`): widget `booking_slots` (starter) in a card beside "Rather ask first?" (the lesson request) and the opening hours. Linked from the lesson request's side column, the Ski School page and the footer's Plan Your Trip column. Only private lessons: a group lesson stays a request ([[booking-templates]]).
- `booking` key: three private lessons from `$private_lessons` (parts.php), priced in the site's base currency in minor units; hours 09:00 to 16:00 every day.
- Gift Cards group (`gift_cards`, `SKI-GIFT-DAY`, `SKI-GIFT-WEEK`, made with `'gift_card'`) on the Buy Lift Passes page, section `#skr-shop-gifts`; the footer links it only while `ECOMMERCE` is on.
- Contact page, section "Getting Here" (`#skr-getting-here`): the Map of places block over the Resort Places collection (`place_entry`, "Add a Place" in the staff bar and shortcuts; two sample places). The footer's address opens it.
- `features`: `forms`, `commerce`, `maps`.

## How are the passes and rental prices drawn now?
- By `catalog_listing`, never by hand (a pass or gift card's icon is one for the whole listing, so it says the kind, not the item): the pass cards of the home and the passes page place price lines (`home_lift`, `home_season`, `home_rental`, `passes_…`), the passes page `season_benefits`, the rental page `rental_list`, all in `shop.php`. A changed product price is seen on every page.
- Each price has the reference price line under it ([[design-template-shop-reference-track]]); a card's text is the product's own description (it was one product's words on every card).
- Without the shop those lists are left out and each section keeps its heading and words.
- A rental product is named "Ski Set, One Day" (was "Rental per day: Ski Set"), so a price line under "Rental, per day" does not say it twice.

## What was left out?
- The parcel lookup link: nothing in this shop is shipped.
- Sample calendar events: the resort's events are a collection with its own samples, no calendar page.

## What did 1.2.1 correct (#17763)?
- The base height "1,150 m" passes `lang()` ("1.150 m"): beside "1.450 m" a Turkish reader took it for a metre and fifteen. Boots of another size are "bedeni ücretsiz değiştirir". Test: `test_skiresort_turkish_figure_and_size`.

## What did 1.2.2 add?
- A picture per rental product: each of `$rental` names an `image`, a drawing in `includes/design_templates/pinegrap-skiresort/` (`skiresort-rental-<key>.jpg`, 1200 × 900: what the set holds, on snow, a sky of its own; inside the middle square). `$shop_card()` takes a sample picture as its last argument: the card then has a 4:3 frame bound to `__image_url` instead of the group's icon (`rental_list`, `rental_catalog`).
- The frame is drawn only with `catalog_item_has_image`; a product without a picture is a card of words. Products a site already has (found by SKU) keep no picture. File names: [[design-template-launch-shop]].

## Which tests cover it?
- `tests/design_template_skiresort_shop_test.php`, `…_public_test.php`, `…_assembly_test.php` (map, private lessons), `tests/booking_templates_test.php`.

Related: docs/memory/designer/design-template-skiresort.md, docs/memory/designer/design-template-refresh-rules.md
