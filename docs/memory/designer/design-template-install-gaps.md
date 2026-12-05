---
name: design-template-install-gaps
description: What publishing a design template leaves undone (architect's review, 2026-12-04): no feature switched on, no booking service, the home page kept, "-2" page names, what a deleted design leaves
---

## What is this?
- The architect's review of the shipped templates, asked by the owner in agent channel message 298 and answered in the channel's note of message 299.
- Tried on a throwaway site on 2026-12-04: a fresh `turkish_default` install, Salon published, Car Dealership published over it, then deleted. The 56 template files were read beside it.
- Nothing here is decided: what a template switches on, what it sets up and what replaces what are the owner's (`workflow/decisions-made-product-154.md`).

## What does a template switch on?
- Found: nothing. `requires` knows only `'ecommerce'` (`_pg_tpl_requirement_met()`, `includes/fn/designer.php`): an unmet one hides the template or skips its page or widget silently.
- Since TF1 a template's `features` list is switched on at its first Publish (`design-template-features.md`); no shipped template fills it yet.

## What does a booking template set up?
- Found: the page and the widget only; no service, staff member or hours, so the widget showed its `no_services` text. Since TF2 every template that places the widget (22 with the cafe, TR2, realestate, TR5, dealership, TR17, architecture, TR21, cityhall, TR26, construction, TR27, homeservices, TR31, and sportsclub, TR44) carries a `booking` key that Publish makes while Bookings has no service, and the journey asks for "Booking hours" for each of them (`design-template-booking.md`).
- Bookings has no on/off switch: `pg_booking_ready()` checks only the schema.
- Trades that take appointments but ship a request form only: gallery, bakery, school, planetarium, zoo, library, skiresort (architecture got its booking page in TR21, cityhall in TR26, construction in TR27, homeservices in TR31, dealership in TR17, sportsclub in TR44).
- Date-range trades (hotel, carrental, travel, campsite, ferry, marina) do not fit the widget as it is.
- The walk-in queue and live chat are in no template.

## What happens to the site's pages?
- The home page stays: published with the dialog's own choices, the template's home page is `/anasayfa` and `/` keeps showing the starter site's home page.
- A page name already taken gets "-2" (`_pg_tpl_unique_page_name()`): Car Dealership over Salon brought 32 of its 58 pages as `anasayfa-2`, `hesabim-2`, `giris-2`, `iletisim-2` and so on. The first template's pages and the starter's stay: the site went from 221 pages to 279.
- Since TF4 the Publish sheet asks on such a site: "Make this the site's design" moves the pages of the same name to the Recycle Bin, gives the names back without "-2" and makes the template's home page the site's; "Install beside it" is the above (`design-template-replace.md`).

## What does deleting the design leave?
- "Delete" in the design's menu moves the design and its pages to the Recycle Bin (`pg_designer_delete_design()`): their addresses answer 404, and a restore brings them back.
- Left behind: the template's four folders, its widgets and its menu items. Nothing removes a template as a whole.

## What else was met?
- `includes/design_templates/pinegrap-bikeshop/` is a folder without its main file: the template is not offered.

Related: docs/memory/designer/booking-templates.md, docs/memory/platform/design-template-install-at-setup.md, docs/memory/workflow/decisions-made-product-154.md
