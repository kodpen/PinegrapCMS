---
name: designer-blocks-cafe
description: The Cafe block family (cafe- prefix, own palette group): counter hero with today's board, brew guide; general blocks placed instead; rules, test
---

## Where does it live?
- `assets/js/style_designer_blocks_cafe.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `cafe-`, palette group "Cafe" (`bi-cup-hot`). Built in the Cafe template's polishing round (`plans/design-template-own-looks-order.md`, `cafe-1`, PR #14023); usable by any café, coffee bar or roaster. The template's home places both blocks since `cafe-2` (#14059, [[design-template-cafe-pages]]).

## Which blocks does it hold?
- `cafe-counter` (Cafe: Counter Hero): eyebrow, `h1`, lead, See the Menu (`btn-primary`) and Book a Table (`btn-outline-secondary`), three facts; beside it a tall picture (`pg-cafe-tall`) and today's board (`pg-cafe-board`, `h2` "Today at the counter"): filter, soup and cake of the day with prices (`pg-cafe-figure`), today's hours. The text rises on load, the board fades in after it.
- The board is dark in every palette: `bg-body text-body border` with `data-bs-theme="dark"`, never a fixed black. Under 992 px it sits under the picture; from 992 px it hangs over its lower left corner.
- `cafe-brew` (Cafe: Brew Guide): header on `bg-body-tertiary` (eyebrow in `text-body-secondary`: small primary text fails there), four `pg-cafe-brew` cards (Espresso, Pour-over, AeroPress, Cold Brew): icon in a round `pg-cafe-method`, `h3`, a line, a `dl.pg-cafe-recipe` of Dose, Water, Brew time, Grind, and the body as five dots (`pg-cafe-dot`, filled `pg-cafe-on`) in one `role="img"` named "Body: n of 5". Cards rise on view (stagger 120); a "See the coffee menu" button under them.

## Why are these not reused blocks?
- The hero is not `bakery-hero` (oven times of the day) nor `salon-hero` (stylists free today): it lists the day's dishes with prices on a board. The brew guide is not `menu-origins` (a bean's origin, process and roast), `features-grid` or `pricing-tiers`: each card is a recipe of four measured facts and a body scale.

## Which general blocks does a café site place instead?
- Menu: `menu-tabs` / `menu-list` / `menu-board`; diet key `menu-legend`; this season's coffee `menu-origins`; catering `catering-packages`; stamp card `loyalty-stamps`; events `events-cards` / `events-list`; cafés `locations-cards`, map `locations-map`; hours `hours-card`; guests' words `testimonial-ratings`; questions `faq-accordion`; call band `booking-cta`. None was extended.

## What do its texts follow?
- "Fine" reads "Yeterli" in the shared keys, so the grinds are "Finely ground", "Medium grind" … "Coarse grind" (İnce, Orta, Orta ince, Kalın); "Time" reads "Zaman", so the fact is "Brew time" (Demleme süresi); "Scale" reads "Büyüme", so the layer is "Body Scale".

## How is it tested?
- `tests/designer_blocks_test.php` checks the file like every family file; `tests/designer_blocks_cafe_test.php` runs it through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, status yellow, `rounded-pill` or `cf-` class, `{var}` filled, no year or month, entrances kept by `_sdFxNormalize()`.
- Then the hero's `h1` then the board's `h2`; four methods, 20 dots, 14 filled; the dark board and the named scale read from the file; the rules through `_pg_designer_block_css_parse()`, each colouring with a theme variable and no hex.
- On the sandbox (cafe-1) both blocks were drawn inside the template's preview in clay-sky, terracotta and cocoa, organic and pill, light and dark, at 1440 and 390 px; `pg_contrast.js` found no text under its minimum.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-cafe.md, docs/memory/designer/designer-blocks-general.md
