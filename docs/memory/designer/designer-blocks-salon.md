---
name: designer-blocks-salon
description: The Salon block family (salon- prefix): in today hero, treatment timeline, aftercare and rebooking; general blocks placed instead; rules, test
---

## Where does it live?
- `assets/js/style_designer_blocks_salon.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `salon-`, palette group "Salon" (`bi-scissors`). Built in step `salon-1` for the Beauty Salon template ([[design-template-salon]]); `salon-2` placed the hero and timeline on the home and the aftercare on the services page ([[design-template-salon-pages]]).

## Which blocks does it hold?
- `salon-hero` (Salon: In Today Hero): eyebrow, `h1`, lead, Book a Chair and See the Treatments, a star and the rating in words. Beside it a tall picture (`ratio pg-salon-tall`, 4:5) and over its corner "In the studio today" (`h2`): three stylists, each a round portrait (`pg-salon-avatar`), `h3` name, craft, and the next free time as a link. The card sits under the picture on a phone, over its lower left corner from 992 px (`pg-salon-float`). Words rise, stylists fade in (stagger 120), on load.
- `salon-ritual` (Salon: Treatment Timeline): a signature treatment (Balayage & Gloss) in five stages; each stage's column is as wide as its minutes from lg up, ten minutes to a column of twelve (`kit.col(name, kids, cols, '6')`), two to a row on md, stacked on a phone.
- Each stage: a time bar (`pg-salon-seg`), the minutes, `h3`, a line. The longest stage's bar is `text-bg-primary`, the others `bg-primary-subtle`. Header with duration, "From" price and a button; three good-to-know facts under it. Header fades, stages rise (stagger 120), on view.
- `salon-aftercare` (Salon: Aftercare & Rebooking): a table in a positioned `table-responsive` named region (caption, `th scope="col"`, a `th scope="row"` per treatment): Lasts, Come back, At home. Beside it a `bg-primary-subtle text-primary-emphasis` card, `h3` "Book your next visit before you leave", three ticks and a button. Header fades, rows fade (stagger 90), on view.

## Why are these not reused blocks?
- No hero carries who is working today (`veterinary-hero` picks a pet, `hero-split` has buttons only). The timeline's widths are durations, not dates (`timeline-horizontal`, `steps-numbered` give order only). The aftercare table holds intervals and care, not ages (`veterinary-ages`) or plans in columns (`compare-table`).

## Which general blocks does a salon site place instead?
- Price menu by category: `menu-tabs` or `services-price-list`. Packages: `pricing-tiers`. Team: `team-profiles`. Booking steps: `steps-numbered`. Lookbook: `image-grid` or `gallery-polaroid`. Loyalty card: `loyalty-stamps`. Clients' words: `testimonial-ratings`. Hours: `hours-card`. Questions: `faq-accordion`. Call band: `booking-cta` or `booking-split`.

## What do its rules and texts follow?
- Rules: `pg-salon-tall` (`--bs-aspect-ratio: 125%`), `pg-salon-float`, `pg-salon-avatar` (3rem), `pg-salon-seg` (0.5rem bar), `pg-salon-figure` (tabular figures, no break). No colour, transition or child selector of their own.
- No status colour; small primary text sits on `bg-body` only. Stylist names (Selin, Deniz, Leyla) are plain strings, not translation keys; the Turkish follows "hizmet" and "randevu" ([[design-template-salon-words]]).

## How is it tested?
- `tests/designer_blocks_salon_test.php` (Node run): headings, no fixed or status colour, no `psl-` class, no year or month, interactions kept; three stylists; five time bars with one primary; the aftercare table's head cells and five row heads. Read from the file: the stage columns add up to twelve, ten minutes each; one caption, the named region. Rules through `_pg_designer_block_css_parse()`.

Related: [[design-template-own-look]], [[designer-blocks-overview]]
