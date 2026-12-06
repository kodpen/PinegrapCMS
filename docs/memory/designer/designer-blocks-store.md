---
name: designer-blocks-store
description: Online Store block family (store-, own group): campaign hero with two offers, shop the look with numbered pins, bought together set; blocks placed instead; test
---

## Where does it live?
- `assets/js/style_designer_blocks_store.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `store-`, rule classes `pg-store-`, palette group "Online Store" (`bi-bag`). Built in the Store template's polishing round (`plans/design-template-own-looks-order.md`, `store-1`, PR #14169). The template's home places `store-campaign` and `store-look` (1.4.0, `store-2`); `store-bundle` is not placed ([[design-template-store-pages]]).
- Boutique and Bookshop place these rather than copy them.

## Which blocks does it hold?
- `store-campaign` (Online Store: Campaign Hero): a `text-bg-primary` panel (badge `text-bg-secondary`, `h1`, lead, Shop Now `btn-secondary`, See the Offers `btn-link text-reset`, three promises) beside an `aside`: `h2` "This week's offers" and two offer links (`h3`, square `pg-store-offer-pic`).
- The first offer on `bg-secondary-subtle` with a `text-secondary-emphasis` eyebrow, the second on `bg-body-tertiary` with a `text-body-secondary` eyebrow. The panel rises on load, the offers fade in after.
- `store-look` (Online Store: Shop the Look): a `figure.pg-store-look` photo with four `pg-store-pin pg-store-pin-n` numbers (`text-bg-primary`, placed in per cent, ringed in `--bs-body-bg`, `aria-hidden`), beside eyebrow, `h2`, lead, an `ol` of the four pieces (`pg-store-num`, thumbnail, `h3`, kind, price), `dl.pg-store-sum` "The whole look" and two buttons. The photo fades in, the list rises (stagger 100).
- `store-bundle` (Online Store: Bought Together): on `bg-body-tertiary`, eyebrow, `h2` "Complete the set", lead; `pg-store-bundle` holds three product cards (1:1 picture, `h3`, price) joined by two `pg-store-plus` signs (`aria-hidden`), three across at every width; beside it a card with "Bought apart" struck through (`text-decoration-line-through`), "Together", a `text-bg-primary` badge "You save $18.00", Add all three to cart.
- `pg-store-sum` has no column gap, so the total's top rule runs unbroken under label and figure (seen broken on the sandbox).

## Why are these not reused blocks?
- The campaign is not `hero-split` (one picture) nor `bento-features` (feature tiles without a page title): it is the page's `h1` on the palette's colour with offers that open categories. The look is not `market-hero` (makers tagged on a collage) nor `realestate-search` (one listing pinned): pins number the pieces of one photo and add up to one total. The set is not `market-basket` (several makers in one order) nor `popup-cart`: it sells three products together for less.

## Which general blocks does a shop place instead?
- Categories `services-image-cards`; promises `services-icon-cards`; reviews `testimonial-ratings`; questions `faq-accordion`; blog `blog-grid`; newsletter `newsletter-inline`; a product's colours `variant-picker`. None was extended.

## What do its prices follow?
- US dollars, each its own key written `79,00 $` in Turkish. `$89.00` and `$24.00` were already keys of the Store template reading Turkish lira, so the family uses $79.00 and $26.00 to keep its sums right in both languages.

## How is it tested?
- `tests/designer_blocks_store_test.php` through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, status colour, `rounded-pill` or `ps-` class, `{var}` filled, no year or month, entrances kept; two offers, four pins and four numbers, two plus signs, the struck price; the hidden pins and signs read from the file; the rules through `_pg_designer_block_css_parse()` with theme variables and no hex or rgb.
- On the sandbox (store-1) the three blocks passed `pg_contrast.js` in the three palettes, two looks, light and dark, at 1440 and 390 px.

Related: docs/memory/designer/design-template-store-theme.md, docs/memory/designer/designer-blocks-general.md
