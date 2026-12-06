---
name: designer-blocks-gallery
description: The Art Gallery block family (artgallery- prefix, not gallery-; own palette group): hang, artist roster, private view invitation; general blocks placed instead; rules, tests
---

## Where does it live?
- `assets/js/style_designer_blocks_artgallery.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); palette group "Art Gallery" (`bi-easel2`). Built in step `gallery-1` of `plans/design-template-own-looks-order.md` (PR #13973) for [[design-template-gallery]].

## Why is the prefix artgallery-, not gallery-?
- The core Creative group matches `gallery-` (`gallery-polaroid`) and is read first, so `gallery-` blocks would land in Creative; `tests/designer_blocks_test.php` refuses a family group on a core prefix. The rule classes are `pg-ag-`; the template's own look stays `pgl-`, which a block never writes.

## Which blocks does it hold?
- `artgallery-wall` (Hang): eyebrow, `h2`, a line, Browse the Works; a `ul.pg-ag-wall` (named, focusable region that scrolls sideways) of five `li.pg-ag-work`; `pg-ag-large` / `pg-ag-small` change the width, at most 78vw. Header fades, works rise (stagger 120) on view.
- A work is a `figure`: the picture in `pg-ag-canvas` (thin frame, mat in the body colour; `width`/`height` keep the frame's height while it loads) and a `figcaption.pg-ag-label`: artist, title in italics, medium and size.
- Under it a `pg-ag-dot` (`text-success` / `text-warning` / `text-danger`, `aria-hidden`) beside the word Available / Reserved / Sold; a work not sold has Enquire, its `aria-label` naming the work.
- `artgallery-roster` (Artist Roster): header column (eyebrow, `h2`, a line, All artists) beside an `ol.pg-ag-roster` of five artists between hairlines: `h3` with the name as a `stretched-link`, medium and studio, and a picture `pg-ag-peek` (alt empty, decoration) shown from lg up only while the line is hovered or focused; its place is kept (`visibility`), so nothing moves. Header fades, names rise (stagger 80).
- `artgallery-invitation` (Private View Invitation): on `bg-body-tertiary`, a centred paper card `pg-ag-card`: spaced "Private View", "You are invited to the opening of", the exhibition as `h2`, its artist, a short rule (`aria-hidden`), a `dl` of Opening night / On view / Where, Request a Private Viewing and Read the Press Release, the free-entry line. The card scales in on view (one effect: no entrance inside another).

## Why are these not reused blocks?
- The hang is not `image-masonry` / `gallery-polaroid` / `photo-proofing`: works at their relative sizes with wall labels and a sale state. The roster is not `team-*`: names as a typographic index, a work instead of a portrait. The invitation is not `museum-exhibition` (poster with picture and facts) or `cta-*`: a printed card with the evening's facts.

## Which general blocks does a gallery site place instead?
- Figures: `stats-counter`. Advisory services: `services-icon-cards`. Buying steps: `steps-numbered`. Collectors' words: `testimonial-grid`. Opening hours: `hours-card`. Rooms to hire: `locations-spaces`. One work up close: `museum-object`. Questions: `faq-categorized`. Live exhibitions, artists and works stay collection lists.

## What do its rules follow?
- Rules `pg-ag-wall`, `pg-ag-label`, `pg-ag-dot`, `pg-ag-roster`, `pg-ag-card`: theme variables only, no transition (motion is the interactions'), descendant selectors only, no `!important`. Sample texts reuse the template's keys (artists, works, mediums); no year or month.

## How is it tested?
- `tests/designer_blocks_artgallery_test.php` (Node run): own group, the prefix the core does not own, one `h2` and only `h3`, no fixed colour, `pgl-` or `opacity-` class, no year or month, every `_fx` kept; five works with labels, states and four enquiries; five linked names with a picture each; the invitation's facts; the rules through `_pg_designer_block_css_parse()`.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/designer-blocks-general.md
