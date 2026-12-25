---
name: designer-blocks-boutique
description: Boutique block family (boutique-, own group): edit hero with a picture stack and a numbered index, gift wrapping, ring size guide with a line to check the scale; Store and general blocks placed instead; test
---

## Where does it live?
- `assets/js/style_designer_blocks_boutique.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `boutique-`, rule classes `pg-boutique-`, palette group "Boutique" (`bi-gem`). Built in the Boutique template's polishing round (`plans/design-template-own-looks-order.md`, `boutique-1`, PR #14187); its home and gift guide place them since `boutique-2` ([[design-template-boutique-pages]]).

## Which blocks does it hold?
- `boutique-edit` (Boutique: Edit Hero): eyebrow "The autumn edit" (`text-body-secondary`), `h1`, lead, Shop the edit `btn-primary`, See the lookbook `btn-link`; under them `h2` "In this edit" and `ol.pg-boutique-index`: four ruled lines (`pg-boutique-no` 01–04, `h3` piece, "Made by" maker and city, price), each line one link.
- Beside it `figure.pg-boutique-stack`: a 4:5 picture and, from 768 px, a square one over its lower left corner in a `--bs-body-bg` frame (hidden on a phone). Words rise on load, pictures and index lines fade in.
- `boutique-wrap` (Boutique: Gift Wrapping): on `bg-body-tertiary`, eyebrow `text-body-secondary`, `h2`, lead; three wrap cards (1:1 picture, `h3`, line, price; the box marked "Most chosen" `text-bg-primary`) beside an `aside` "In every gift parcel" (four lines), Send as a gift.
- Under 576 px a wrap card is a row: a 7 rem picture (`pg-boutique-wrap-pic`) beside its words, so three wraps do not stack three screens of pictures.
- `boutique-sizes` (Boutique: Ring Size Guide): eyebrow, `h2`, how to use it; an `ol` of six sizes (US 5–10), two across on a phone, three from 576 px: a ring `pg-boutique-ring pg-boutique-ring-<us>` drawn at its inside diameter in CSS millimetres (`aria-hidden`, border in `--bs-primary` outside the width), `h3` "Size 6", "EU 52", diameter and circumference on two lines. Beside it three paper-strip steps and Ask for a free ring sizer.
- Under its lead a 54 mm line, `pg-boutique-ring-check`, to lay a bank card's short side on: a phone draws a CSS millimetre at two thirds of a real one.
- Circumference = diameter × π and the EU size is the circumference rounded (tested).

## Why are these not reused blocks?
- The edit is not `store-campaign` (offers on the palette's panel), `market-hero` (makers tagged on a collage), `florist-hero` (an arch with a card) nor `hero-split` (one picture): its pieces are an indexed contents list. Wrapping is not `pricing-tiers` (plans with features). The size guide is not `bakery-cakes` (cakes by servings) nor `bikeshop-sizes` (a chart keyed to a drawing): rings at true size to lay a ring on.

## Which blocks does a boutique place instead?
- Online Store: `store-campaign`, `store-look` (the lookbook's shop the look), `store-bundle` ([[designer-blocks-store]]). General: categories `services-image-cards`, promises `services-icon-cards`, reviews `testimonial-ratings`, care guide `faq-accordion`, journal `blog-grid`, newsletter `newsletter-inline`, colours `variant-picker`, makers `team-grid`.

## What do its texts follow?
- US dollar prices as their own keys in the `84,00 $` form, measurements as keys with a decimal comma (`15,7 mm`).

## How is it tested?
- `tests/designer_blocks_boutique_test.php`: the shared family checks (as Store); headings, four index numbers, three wraps with one marked, six rings with US and EU sizes; ring widths and π read from the file; the rules through `_pg_designer_block_css_parse()` with theme variables and no hex or rgb.
- On the sandbox (boutique-1) the blocks were drawn in the home preview in rosewood, plum, burgundy × elegant, pill × light, dark at 1440 and 390 px: `pg_contrast.js` found no text under its minimum, no sideways scroll.

Related: docs/memory/designer/design-template-boutique.md, docs/memory/designer/designer-blocks-general.md
