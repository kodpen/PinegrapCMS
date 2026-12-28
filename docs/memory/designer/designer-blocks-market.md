---
name: designer-blocks-market
description: Marketplace block family (market-, own group): makers' hero with tagged pieces, maker spotlight, one cart basket; blocks placed instead; test
---

## Where does it live?
- `assets/js/style_designer_blocks_market.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `market-`, rule classes `pg-market-`, palette group "Marketplace" (`bi-shop`). Built in the Marketplace template's polishing round (`plans/design-template-own-looks-order.md`, `market-1`, PR #14123); the template's home, sell and maker pages place the blocks since `market-2` ([[design-template-market-pages]]).

## Which blocks does it hold?
- `market-hero` (Marketplace: Makers' Hero): eyebrow, `h1`, lead, Shop by category `btn-primary`, Meet the makers `btn-secondary`, the five categories as small `btn-secondary` links with icons.
- Beside it `pg-market-collage`: one tall and two short pictures (one column under 576 px), each a `figure` with a `figcaption.pg-market-tag` (maker, city) on `--bs-body-bg`; under it an `aside` card "One cart for every shop" (`h2`). Text rises on load, the note fades in after.
- `market-maker` (Marketplace: Maker Spotlight): on `bg-body-tertiary`, a card with a 21:9 cover, the maker's portrait `pg-market-avatar` half over its edge, eyebrow "Maker of the month" (on the card's `bg-body`), `h2` shop name, maker and city, five stars (`text-primary`, one `role="img"` named "4.9 out of 5 stars") with the score and review count in words, the story, `dl.pg-market-facts` (Category, Pieces, Ships in), Visit the shop / Read the reviews.
- Beside it "From the shop" (`text-body-secondary`) and `pg-market-pieces`: three piece cards (1:1 picture, `h3`, `pg-market-price`), three across at every width so a phone does not stack three screens of pictures; All Makers. The card fades in, the pieces rise (stagger 120).
- `market-basket` (Marketplace: One Cart): eyebrow, `h2` "Many makers, one order", lead, three points (`h3`: one cart, tracked delivery, easy returns), beside a `pg-market-basket` card: "Your basket" with a `text-bg-primary` badge "3 makers", a `pg-market-group` per maker (shop icon and name over the piece's thumbnail, title, price), `dl.pg-market-sum` (Subtotal, One delivery, Total), Checkout.

## Why are these not reused blocks?
- The hero is not `realestate-search` (one listing pinned with its facts) nor `hero-split` (one picture): its pictures name who made each piece. The spotlight is not `team-profiles` (people and roles) nor `portfolio-studio`: it is a shop with a rating, facts and its pieces. The one cart is not `steps-numbered` nor `popup-cart` (a pop-up's added item): it shows several makers' pieces adding up to one order.

## Which general blocks does a marketplace site place instead?
- Categories `services-image-cards`; steps `steps-numbered`; promises `services-icon-cards`; reviews `testimonial-ratings`; questions `faq-accordion`; invitation to sell `cta-inline`; Journal `blog-grid`; newsletter `newsletter-inline`. None was extended.

## What do its texts follow?
- Sample makers, pieces and prices are the template's own, so their Turkish keys already existed; prices in US dollars, in Turkish in lira ([[designer-blocks-turkish-prices]]).

## How is it tested?
- `tests/designer_blocks_market_test.php` through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, status colour, `rounded-pill` or `pmk-`/`mk-` class, `{var}` filled, no year or month, entrances kept; each block's headings, three tags, five category links, three prices, three basket groups, one summary; the stars' name read from the file; the rules through `_pg_designer_block_css_parse()` with theme variables and no hex.
- On the sandbox (market-1) the three blocks were drawn in the home preview in pine, terracotta, sunset × organic, pill × light, dark at 1440 and 390 px: `pg_contrast.js` found no text under its minimum, no sideways scroll.

Related: docs/memory/designer/design-template-market.md, docs/memory/designer/designer-blocks-general.md
