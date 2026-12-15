---
name: design-template-install-gaps
description: What Publish of a design template sets up and leaves undone: features, booking samples, a site's pages ("-2" names, home page), what Delete takes, gaps open (queue, live chat)
---

## What is this?
- Where the architect's review of the shipped templates (2026-12-04, asked by the owner in agent channel message 298) stands. The owner's answer (`workflow/decisions-made-product-154.md`, `-156.md`, `-157.md`) is built; the rules for a template change: `design-template-refresh-rules.md`.

## What does a template switch on?
- Its `features` list, at its first Publish (`design-template-features.md`); 46 of the 55 `pinegrap-*` templates carry one.
- `requires` knows only `'ecommerce'` (`_pg_tpl_requirement_met()`, `includes/fn/designer.php`): an unmet one hides the template or skips its page or widget silently, unless the template's `features` switch it on for a role 0 to 2 user ([[design-template-feature-requirements]]).

## What does a booking template set up?
- The 22 templates that place the booking widget carry a `booking` key that Publish makes while Settings › Bookings has no service, and the journey asks for "Booking hours" for each of them (`design-template-booking.md`).
- Bookings has no on/off switch: `pg_booking_ready()` checks only the schema.
- A request form only, no booking page: gallery, bakery, school, planetarium, zoo, library, skiresort.
- Date-range trades (hotel, carrental, travel, campsite, ferry, marina) do not fit the widget as it is and get none.

## What does a template with sample events set up?
- A top-level `events` key (calendar name, dated items) makes the calendar and its events at Publish while the site has no event to come (`design-template-events-key.md`).

## What happens to the site's pages?
- A site with a home page, or a page whose name the template brings too, is asked in the Publish sheet (`design-template-replace.md`).
- "Make this the site's design" moves the pages of the same name to the Recycle Bin, keeps the names without "-2" and makes the template's home page the site's.
- "Install beside it" keeps the earlier pages: a taken name gets "-2" (`_pg_tpl_unique_page_name()`) and `/` keeps the old home page. In the review, Car Dealership beside Salon brought 32 of its 58 pages as `anasayfa-2`, `hesabim-2` and so on.

## What does deleting the design take?
- "Delete" in the design's menu moves the design and its pages to the Recycle Bin (`pg_designer_delete_design()`); a restore brings them back.
- A design made from a template also takes the components and the folders left empty its template made; its menus are links inside its header and footer components and go with them (`design-delete-template-parts.md`).

## What is still open?
- The walk-in queue and live chat are in no template: `queue.php` needs a place id a template cannot name (`design-template-salon-shop-map.md`).
- `includes/design_templates/pinegrap-bikeshop/` is a folder without its main file: the template is not offered.

Related: docs/memory/designer/design-template-refresh-rules.md, docs/memory/designer/booking-templates.md, docs/memory/platform/design-template-install-at-setup.md, docs/memory/workflow/decisions-made-product-154.md
