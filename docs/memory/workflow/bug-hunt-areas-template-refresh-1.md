---
name: bug-hunt-areas-template-refresh-1
description: Bug hunt of the template-refresh features TR1, TR3-TR8 (2026-12-08, PR #14233): the booking widget's focus on load fixed, what read clean on a sandbox install of the seven templates
---

## Which area and files?
- The system features the template-refresh plan put into sector templates: TR1 salon (#13367: gift cards, map), TR3 courses (#13402: course blocks), TR4 law (#13407: map), TR5 realestate (#13413: booking, map), TR6 market (#13414: reviews, Favourites, Google reviews), TR7 charity (#13415: Volunteer Shifts), TR8 store (#13417: Google reviews, affiliate sign-up). Their files under `includes/design_templates/` and the widgets they place. Hunted in PR #14233.

## What was fixed?
- The booking widget (`assets/js/pg_booking.js`) focused its first step's heading on page load, so the page scrolled down to the widget and a keyboard user skipped the header and menu; the heading showed a focus ring before anything was pressed (seen on Real Estate's Book a Viewing Online). `start()` now draws the first step with `show(step, false)`; a step reached by a press still focuses its heading. Test: `test_booking_widget_start_keeps_focus`.

## What read clean?
- A real install of all seven templates on one sandbox (`pg_design_template_install()` with Turkish starters), then Publish (`pg_design_template_publish_run()`): no warning, every page key written, the `place_entry` forms with their number fields, the charity offer's `free_days` box field with seven options.
- Shop off: the salon's gift cards section and cart link and the market's Favourites links leave nothing behind. Maps off: the map picture leaves and the place cards stand; Maps on: the consent card and "Show the map". `#getting-here` links land on the section in salon, law and realestate.
- Salon gift card: added from the services page, the cart asks for the recipient's e-mail, sender, message and delivery date; no tax, no shipping.
- Booking with no service shows the widget's own line; with Publish's sample viewings the three services list.
- Course blocks stay hidden with no course set up; their `data-pg-course-*` marks match `pg_course.js`. Store affiliate page and charity My Account signed in; market product reviews with stars.
- Light and dark at 1440 and 390 px: no sideways scroll, no script error, no fixed colour that ignores the theme.

## What did a sandbox install teach?
- Starters made by `StyleDesigner.starterTree()` without `window.sdDesign.i18n` come out in English; give the installer's `designer_i18n` map first, or the pages show English widget text that a real install does not.
- Publish's sample bookings are made only while Settings › Bookings has no service, so the second booking template on one sandbox shows the first one's services.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/design-template-salon-shop-map.md, docs/memory/designer/design-template-realestate-booking-map.md
