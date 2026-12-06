---
name: designer-blocks-realestate
description: Real Estate block family (realestate-, own group): search hero with the newest listing, key facts with the energy scale, neighbourhood guide; blocks placed instead; test
---

## Where does it live?
- `assets/js/style_designer_blocks_realestate.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `realestate-`, rule classes `pg-realestate-`, palette group "Real Estate Agency" (`bi-house-door`). Built in the Real Estate template's polishing round (`plans/design-template-own-looks-order.md`, `realestate-1`, PR #14087); the template's pages place the blocks in `realestate-2`.

## Which blocks does it hold?
- `realestate-search` (Real Estate: Search Hero): `h1`, lead, a search card (Homes to Buy `btn-primary`, Homes to Rent `btn-secondary`, All Listings, five kinds of home as small `btn-outline-secondary` links, four neighbourhoods).
- Beside it a 4:3 picture with the newest listing pinned (`pg-realestate-pin`, `h2`): "Newly listed" `text-bg-primary` badge, title, price (`pg-realestate-price`), bedrooms, bathrooms, m² (`pg-realestate-specs`). Text rises on load, the pin fades in after; under 992 px it sits under the picture.
- `realestate-facts` (Real Estate: Key Facts): `h2`, address line, `dl.pg-realestate-facts` of eight facts (two across, four from 768 px).
- Its energy rating `h3` and `ol.pg-realestate-energy` A to G as growing bars on `--bs-secondary-bg`, the home's class `pg-realestate-here text-bg-primary`, the list one `role="img"` named "Energy rating: B".
- Beside the facts the price card `pg-realestate-aside` (sticky from 992 px): asking price `h3`, price a m², Ask for a viewing (`btn-primary`), Book a Viewing Online (`btn-secondary`), the agent.
- `realestate-areas` (Real Estate: Neighbourhood Guide): on `bg-body-tertiary` (eyebrow in `text-body-secondary`), three `pg-realestate-area` cards: picture (`pg-ratio-16x9`), `h3` with icon, a line, `dl.pg-realestate-costs` (To buy, per m² / To rent, a month), "On foot" minutes as `pg-realestate-specs`, Homes here (`btn-outline-primary`, on the card's `bg-body`). Cards rise on view (stagger 120).

## Why are these not reused blocks?
- The hero is not `dealership-finder` (body styles as big icons, no picture) nor `carrental-hero` (a trip slip): it pins one listing with its price and size. Key facts is not `hotel-room` (a room's pictures and rate a night) nor `stats-*`: it is one home's measured facts with an energy scale. The guide is not `locations-cards` (a branch's address and hours) nor `travel-destination` (seasons): each card holds what living there costs and walking times.

## Which general blocks does an estate agency site place instead?
- `stats-counter`, `services-icon-cards`, `team-profiles`, `steps-numbered`, `testimonial-ratings`, `faq-accordion`, `locations-map`, `booking-cta`, `blog-grid`. None was extended.

## What do its texts follow?
- The shared key "Real Estate" reads "Gayrimenkul Hukuku" (the Law template's practice area), so the group is "Real Estate Agency" (Emlak Ofisi). "Just listed" reads "Yeni ilanlar"; the badge on one home is "Newly listed" (Yeni ilan).

## How is it tested?
- `tests/designer_blocks_realestate_test.php` through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, status colour, `rounded-pill` or `pre-`/`re-` class, `{var}` filled, no year or month, entrances kept; each block's headings, facts, eight fact cells, one marked energy class, three cards; the scale's name read from the file; the rules through `_pg_designer_block_css_parse()` with theme variables and no hex.
- On the sandbox (realestate-1) the three blocks were drawn in the home preview in nordic, clay-sky, ocean × modern-sharp, layered × light, dark at 1440 and 390 px: `pg_contrast.js` found no text under its minimum, no sideways scroll.

Related: docs/memory/designer/design-template-realestate.md, docs/memory/designer/designer-blocks-general.md
