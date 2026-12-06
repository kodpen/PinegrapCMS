---
name: designer-blocks-theatre
description: The Theatre block family (theatre- prefix): curtain up with tonight's running order, season playbill, seat plan in price bands, cast and creatives; blocks placed instead; tests
---

## Where does it live?
- `assets/js/style_designer_blocks_theatre.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `theatre-`, palette group "Theatre" (`bi-ticket-perforated`). Built in `theatre-1` for [[design-template-theatre]]; `theatre-2` places it.

## Which blocks does it hold?
- `theatre-curtain` (Curtain Up): a dark band (`data-bs-theme="dark"`), the production as `h1` (`pg-display-xl`), credits, a line, length, age and stage as icon facts, two buttons. Beside it the stage (`pg-theatre-stage`): the scene under a pelmet, a drape each side, footlights (`pg-theatre-lights`); under it `h2` Tonight and an `ol.pg-theatre-running` of four `<time>`s (doors, curtain up, interval, curtain down).
- `theatre-season` (Season Playbill): on `bg-body-tertiary`, `h2`, a line, a link; an `ol.pg-theatre-bill` of four productions, each a 2:3 poster, its number (`pg-theatre-no`), `h3` title, credits, genre, run and stage, the state as an icon-plus-word pill, Dates and Tickets.
- `theatre-seats` (Seat Plan): `h2`, a `ul` of three bands (swatch, `h3` name, view, "$45 a seat"), the access note, two buttons. Beside it the plan (`pg-theatre-plan`, `aria-hidden`): the stage's edge as an arc, then three levels, ten rows of seats.
- `theatre-cast` (Cast and Creatives): `h2`, `h3` Cast and `h3` Creative Team, each a `dl.pg-theatre-credits` (a `div.pg-theatre-credit` holding `dt` part, `dd` name, a dotted leader between), and a note from the director as `figure`/`blockquote`, Book Tickets, Buy a Programme.

## Why are these not reused blocks?
- No hero draws a stage beside a running order. The playbill is not `events-list` / `events-cards` (a date card per event) nor `music-tour` (a line per show and city): a production has a run, a stage and a state, not a date. `restaurant-counter` draws six seats at a counter, not a house in price bands. `filmstudio-credits` rolls credits under a film still; `team-*` are photo cards.

## Which general blocks does a theatre site place instead?
- Box office hours `hours-card`; hire `locations-spaces`; friends tiers `pricing-tiers`; people `team-profiles`; figures `stats-counter`; reviews `testimonial-grid`; access performances `features-grid`; `faq-accordion`. Tickets stay catalog widgets.

## How are the drawings made?
- The drapes are the theme's colour folded by a repeating gradient of the page's colour (`color-mix()` behind `@supports`, the subtle border before); on load they slide outward (`slide-left`, `slide-right`) while the scene is revealed (`reveal`), from `props._fx`.
- A row of seats is one node: a repeating radial gradient on a fixed width (`pg-theatre-seats-w1`…`w6`, `max-width: 100%`): a light layer tree. The bands (`pg-theatre-band`, `-1` to `-3`) set `--pg-seat`: the primary, its mix with `--bs-secondary-color`, that grey; the legend's swatches share them.
- Small text: eyebrows `text-body-secondary`, times `--bs-emphasis-color`; second buttons `pg-theatre-second` (focus ring) ([[designer-block-theme-colours]]).
- Class names are written whole (`bands`, `widths`): the family test reads a joined name as an unknown rule.

## Translation choices
- "Stage" is "Aşama" in the shared keys: the layer is "Theatre Stage" (Sahne), the plan's label "The stage". "Production" is "Üretim": the layer is "The Production" (Oyun). Playbill "Sezon Afişi", programme "Oyun Kitapçığı", "a seat" "koltuk başı".

## How is it tested?
- `tests/designer_blocks_theatre_test.php` (Node): the shared checks, then classes, words, headings, interactions; nine lamps, four productions, three levels and ten rows, nine credits; hidden drawings read from the file; rules: theme variables only, no `!important` or child selector.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/designer-blocks-overview.md
