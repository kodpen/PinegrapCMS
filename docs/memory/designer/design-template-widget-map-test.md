---
name: design-template-widget-map-test
description: The widget map test (TG3): feature widgets placed, hand-built stand-ins refused, the known list (60 entries, 73 at the start), the three allowed schedule blocks
module: design_template_widget_map
---

## What does it check?
- `tests/design_template_widget_map_test.php`, over every `includes/design_templates/*.php`. Owner (2026-12-19, `workflow/decisions-made-product-264.md`): a template's content is blended with the system widgets. The map: [[design-template-widget-map]].
- Placed: each `features` word has its carrier (`pg_design_template_widget_map_requirements()`).
- `commerce` a `catalog_listing` and `catalog_item_view` on `product`, `shopping_cart` on `cart`, `express_order` on `checkout`, `order_view` on `order`.
- `tickets` a listing with a `gives_tickets` product or `calendar_event_view`; `courses` the course block or a listing with a `private_folder` product; `calendars` `calendar_view` and `calendar_event_view`; `forms` `custom_form` on `contact`; `maps` the Map of places block; `site_push` the push ask block on `newsletter`. All 56 met it when the test came in.
- Refused outside a widget's tree (Architect 2026-12-19, [[design-template-widget-census]]): `product_price`, `product_cards`, and for new templates `event_list`, `calendar_grid`, `form_fields`. A failure names the template, the page, the node's path and the sign.

## How are the two product signs read?
- `product_price`: a node whose whole text is a price ("$8.00", "From $799.00", "180 TL") equal to a catalog product's price in that currency, when a product of that price is named on the same page as a node's whole text or designer label. A product goes by its title, the part after its last ": " (Stalls) or before its first ", " (Orbit Mini).
- Without the name on the page an equal amount is chance, another thing's price; `_test_dtwm_not_products()` names those pages: pharmacy services, salon price list, florist delivery fee, zoo adopt, travel and wedding deposit sentences.
- `product_cards`: a parent whose children of one tag hold catalog product titles, as a whole node text, at one depth, two different titles or more. Names in running text, or in sections of a different shape, are no row.
- Inside a widget's tree nothing is a sign; a shared part (`templateShared`) is read as the page.

## What is on the list?
- `_test_dtwm_known()`: entries "template|page|sign" with their reason, 73 when it came in; `_test_dtwm_known_start()` is the count now and only goes down. Gone so far, among others: Online Courses ([[design-template-courses-shop]]), Launch ([[design-template-launch-shop]]), Ski Resort, Photo and two of Events ([[design-template-events-map-news]]).
- It began as the census's 18 templates, and theatre (price bands, Friends), museum (ticket and membership prices) and photo (its shoot deposits, listed by the shop since 2.2.0), whose prices the census's name match missed.
- Pages beyond the census's: bakery cakes, florist subscriptions, launch home, camera, specs and compare, skiresort rental (prices).

## Which blocks are allowed by name?
- `_test_dtwm_allowed()`, by template, page, sign and block label: clinic `Doctors' Week` (home, doctors), zoo `Today's Schedule` (home, today), events `Programme` (home, programme), decision 4471. They redraw no calendar event or record and no widget carries them; a new block on those pages is not allowed.

## How does a template leave the list?
- Market left it (six entries): lists on its home, categories and gift guide, a basket sample without prices ([[design-template-market-listings]]).
- Its TF step turns the cards and prices into the `catalog_listing`'s tree (`designer/design-template-guards.md`). The test then fails with "is no longer drawn: take it off": the same PR removes the entries and lowers `_test_dtwm_known_start()`. Nothing is ever added.
- A new template is on no list. Bike Shop, the first, failed once on a bike's price written on its home and passed with a catalog listing there ([[design-template-bikeshop-tests]]).

Related: docs/memory/designer/design-template-widget-map.md, docs/memory/designer/design-template-widget-census.md
