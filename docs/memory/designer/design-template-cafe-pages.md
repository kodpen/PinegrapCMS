---
name: design-template-cafe-pages
description: Cafe template 1.4.0 (cafe-2): the home on the Counter Hero and Brew Guide, the paired offers band, motion on the signature pages, what stayed, the theme check, the test
---

## What does the home hold since 1.4.0?
- Counter Hero (`$counter_hero`, label "Cafe Hero"): words rise on load, See the Menu and Book a Table (`btn-outline-secondary`: the hero sits on the page background, no tint), a tall picture and today's board (`data-bs-theme="dark"`, fades in after the words) with the Old Town café's hours from `$cafes`.
- Then the favourites widget, the Brew Guide (`$brew_guide`, label "Cafe (Brew Guide)", its button opens the menu), the cafés, one band "Coffee Club and Catering" with the stamp card and the catering offer side by side, the events widget, what guests say (sample words, then `google_reviews`) and the posts.
- Gone from the home: the four quick-action cards, the numbers band and this season's coffee (still on the menu page).

## Where is the motion?
- `$fx`, `$rise` (slide-up on view, stagger) and `$fade_in` in `pinegrap-cafe.php`, interactions on nodes only. Home: hero and board on load, section headings fade, card rows rise. Menu: the origins and "Before You Order" rise. Locations: each café's picture fades. Corporate: services, packages and the three steps rise. Events: the private-event picture fades. The reservation page stays still: a form page.

## What stayed?
- Every form, widget, binding and link: the reservation and quote forms, the event cards' Book a Table, the Locations cards' `?cafe=`, the comments and reviews. The menu, locations and corporate sections already had the structure of the general blocks cut from them (`menu-legend`, `menu-origins`, `catering-packages`, `loyalty-stamps`, `locations-cards`). Installed designs are unchanged.
- The block rules ship through `pg_design_template_user_styles(array('locations-map', 'cafe-counter', 'cafe-brew'))`.

## What was opened?
- Sandbox `design_preview.php?template=pinegrap-cafe&page=<key>&look=<look>&palette=<palette>`: home, menu, locations, corporate, events, reservation in clay-sky, terracotta, cocoa × organic, pill × light, dark × 1440, 390 px (144 loads, reduced motion, `pg_contrast.js` over `main`): no text under its minimum, no sideways scroll, no PHP warning, no page error. No fixed colour needed a fix.

## Which test covers it?
- `test_design_template_cafe_pages_on_the_cafe_blocks` in `tests/design_template_cafe_test.php`; `test_design_template_cafe_follows_the_theme` now asks the hero for the outline secondary.

Related: docs/memory/designer/design-template-cafe.md, docs/memory/designer/designer-blocks-cafe.md, docs/memory/designer/design-template-cafe-theme.md
