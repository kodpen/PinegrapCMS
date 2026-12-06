---
name: designer-blocks-veterinary
description: The Veterinary block family (veterinary- prefix): pet picker hero, pet health passport, pet age chart with life stages; general blocks placed instead; rules, test
---

## Where does it live?
- `assets/js/style_designer_blocks_veterinary.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `veterinary-`, palette group "Veterinary" (`bi-heart-pulse`). Built in `veterinary-1` for the Veterinary template ([[design-template-veterinary]]); Placed by `veterinary-2`: [[design-template-veterinary-pages]].

## Which blocks does it hold?
- `veterinary-hero` (Veterinary: Pet Picker Hero): eyebrow, `h1`, lead; `h2` "Who is coming in?" over a `ul` of four pet tiles (`pg-veterinary-pet`: icon round, `h3` name as a `stretched-link`, one line). The emergency line follows as a `tel:` link (`link-primary`, icon). Beside it a 4:3 picture with "Next free time" (`pg-veterinary-float`: under the picture on a phone, over its lower corner from 992 px). Words rise, tiles rise (stagger 100), the free time fades in, on load.
- `veterinary-passport` (Veterinary: Pet Health Passport): words, three ticks and Book a First Visit beside a card: a `text-bg-primary` head (icon, "Pet Health Passport", a monospace number), the pet (round picture `pg-veterinary-avatar`, `h3` name, breed), an "Up to date" badge (icon and word), a `dl.pg-veterinary-facts` (Age, Weight with its ideal range, Microchip, Vet), then `h4` Vaccinations.
- The passport's vaccinations are a table (caption, `th scope="col"`, a `th scope="row"` per vaccine; given and next due as "8 months ago", "In 4 months"). Words fade, the card scales in, rows fade one by one, on view.
- `veterinary-ages` (Veterinary: Pet Age Chart): eyebrow, `h2`, a lead; a table in a positioned `table-responsive` named region: Pet's age (row head), Cat, Small dog, Large dog, Life stage (a `bg-body border` badge: icon and word, Young, Adult, Senior). Beside it the three stages (icon round, `h3` stage · its years, the care it needs) and See the Health Plans. Header fades, rows fade (stagger 90), on view.

## Why are these not reused blocks?
- No hero chooses by kind of pet (`recruitment-search` searches, `hero-split` has buttons). The passport is a record card with facts and a table, not a job sheet (`homeservices-jobsheet` is a hero with a visit's facts). The age chart's rows are ages with three figures and a stage, not readings with an action (`pharmacy-readings`) or plans in columns (`compare-table`).

## Which general blocks does a veterinary site place instead?
- Services: `services-icon-cards`. Health plans: `pricing-tiers`. First visit: `steps-numbered`. Vets: `team-profiles`. Is it an emergency: `clinic-care` (three levels, each with its button). Opening hours: `hours-card`. Owners' words: `testimonial-grid`. Figures: `stats-counter`. Call band: `booking-cta`.

## What do its rules and texts follow?
- Rules: `pg-veterinary-pet` (border follows hover and `:focus-within`), `pg-veterinary-round` (a 3.5rem round), `pg-veterinary-float`, `pg-veterinary-avatar` (4.5rem), `pg-veterinary-facts` (two columns), `pg-veterinary-figure` (tabular figures, no break). No colour, transition or child selector of their own.
- No status colour: the emergency line is a primary link; the passport's state and the life stages are an icon and a word. Small primary text sits on `bg-body` only.
- Measured on the Veterinary template's three palettes and two looks, light and dark, at 1366 and 375 px: no text under 4.5:1 (3:1 large), no sideways scroll.

## How is it tested?
- `tests/designer_blocks_veterinary_test.php` (Node run): headings, no fixed or status colour, no `pvt-`/`vt-` class, no year or month, interactions kept; four pet tiles with links, the free time; the passport's facts, head cells and badge; six age rows with four cells and a stage badge each. Read from the file: two captions, the named region, the `tel:` link. Rules through `_pg_designer_block_css_parse()`.

Related: [[design-template-own-look]], [[designer-blocks-overview]]
