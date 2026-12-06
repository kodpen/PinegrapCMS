---
name: design-template-salon-pages
description: Beauty Salon template 1.4.0 (salon-2): the home on the In Today Hero and Treatment Timeline, aftercare on the services page, motion on the signature pages, what stayed, the theme check, the test
---

## What does the home hold since 1.4.0?
- In Today Hero (`$salon_hero`, label "Salon Hero"): words rise on load, Book a Chair (the request form) and See the Treatments, a star in the palette's primary and the rating in words; beside them a tall picture and "In the studio today" with Selin, Deniz and Mira from `$team` (name, role, neutral portrait), each free time a link to `book_online`.
- Then the categories, the Treatment Timeline (`$salon_ritual`, label "Salon Treatment Timeline"), the team on the grey band, the lookbook strip, what clients say (sample words, then `google_reviews`) on the grey band, the posts and the booking band.
- Gone from the home: the hours card on the hero (the footer keeps the hours), the favourites list with its picture, and the three booking steps (the request page keeps "What happens next"). The unused `$step` builder and the `psl-hero` rules are removed.

## How does the timeline fit the salon's balayage?
- It is filled from `$services['balayage']` (Balayage & Highlights, 180 minutes, From $150): five stages of 30, 30, 60, 30 and 30 minutes, one column of twelve is fifteen minutes in the template (the palette block counts ten). Its button books the treatment (`?service=`).

## Where is the aftercare?
- Services page, after the category price lists and before the packages: `$salon_aftercare` (label "Salon Aftercare"), five rows named by the services' own titles (Cut & Blow-dry, Colour & Gloss, Balayage & Highlights, Gel Manicure, Brow & Lash Lift), the rebooking card linking the request form. The packages moved to the grey band, the FAQ to the page background.

## Where is the motion?
- `$fx`, `$rise` and `$fade_in` at the top of `pinegrap-salon/pages_public.php`, interactions on nodes only. Home: hero on load, headings fade, card rows rise. Services: each category's words fade, its price list rises; aftercare rows fade one by one; packages rise. Team: profiles rise. Lookbook: each category's pictures rise. About: the picture fades, the values rise. `appointment` and `book_online` stay still: form pages.

## What stayed?
- The Appointments form with its statuses and comment threads, the booking widget on `book_online`, the gift cards with the shop, the newsletter band, every search section and booking link. Installed designs are unchanged.
- The block rules ship through `pg_design_template_user_styles(array('locations-map', 'salon-hero', 'salon-ritual', 'salon-aftercare'), $salon_css)`.

## What was opened?
- Sandbox `design_preview.php?template=pinegrap-salon&page=<key>&look=<look>&palette=<palette>`: home, services, team, lookbook, about, appointment in plum, rosewood, burgundy × elegant, pill × light, dark × 1440, 390 px (144 loads, reduced motion, `pg_contrast.js` over `main`): no text under its minimum, no sideways scroll, no PHP warning, no page error. `book_online` cannot be previewed (404 placeholder).

## Which test covers it?
- `test_salon_pages_on_the_salon_blocks` in `tests/design_template_salon_test.php`.

Related: docs/memory/designer/design-template-salon.md, docs/memory/designer/designer-blocks-salon.md, docs/memory/designer/design-template-salon-theme.md
