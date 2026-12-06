---
name: designer-blocks-bookshop
description: Bookshop block family (bookshop-, own group): staff picks with shelf talkers, a book's first page to read, the book club's weekly readings; blocks placed instead; test
---

## Where does it live?
- `assets/js/style_designer_blocks_bookshop.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `bookshop-`, rule classes `pg-bookshop-`, palette group "Bookshop" (`bi-book-half`). Built in the Bookshop template's polishing round (`plans/design-template-own-looks-order.md`, `bookshop-1`, PR #14190); the template's pages place the blocks in `bookshop-2`.
- The template's own `bk-` pictures and User Styles stay in `includes/design_templates/pinegrap-bookshop.php`.

## Which blocks does it hold?
- `bookshop-picks` (Bookshop: Staff Picks): eyebrow, `h2`, lead; the book of the week on a `text-bg-primary` panel (cover, badge `text-bg-secondary`, `h3`, author, the note in a `pg-bookshop-quote` bar in the panel's own text colour, who picked it, price, Add to basket `btn-secondary`, Read the first page `btn-link text-reset`) beside three cards: cover, `h3`, author, a `pg-bookshop-talker` shelf talker, who wrote it, price. The panel fades in, the cards rise (stagger 120).
- `bookshop-excerpt` (Bookshop: First Page): on `bg-body-tertiary`, the cover over a `dl.pg-bookshop-facts` (author, format, pages, reading time) beside eyebrow (`text-body-secondary`), `h2`, lead, the opening page (`article.pg-bookshop-page` on `bg-body`: `h3` "Chapter One", the first paragraph's letter dropped by `pg-bookshop-dropcap`), price, Add to basket `btn-primary` and Reserve a copy, a solid `btn-secondary` (an outline loses its contrast on grey).
- `bookshop-readalong` (Bookshop: Read Along): cover, eyebrow, `h2`, lead, the next meeting on `bg-primary-subtle text-primary-emphasis` (a weekday and time, no date), Join the book club and Buy the book; beside it `ol.pg-bookshop-weeks`: four weeks on a line, each a `pg-bookshop-week` number (`aria-hidden`; this week `text-bg-primary`, the others `bg-body-secondary`), `h3` with the chapters, what to look for, the pages. One week carries the badge "This week".

## Why are these not reused blocks?
- The picks are not `store-campaign` (an offer panel beside category tiles) nor `testimonial-*` (a customer's words): each book carries the bookseller's own note and name. The first page is not `features-alt` or `showcase-floating` (a feature beside a picture): it is a book's printed text to read. The readings are not `timeline-vertical` (dated events) nor `booking-week` (a weekly timetable): they cut one book into numbered parts.

## Which general blocks does a bookshop place instead?
- Categories `services-image-cards`; promises `services-icon-cards`; this week's offers `store-campaign`; a set `store-bundle`; reviews `testimonial-ratings`; questions `faq-accordion`; events `events-cards`, `events-list`; blog `blog-grid`; newsletter `newsletter-inline`. None was extended; no block was added to a general group file.

## What do its prices follow?
- US dollars, written `18,00 $` in Turkish: `$14.00`, `$18.00` and `$19.00` were already keys in that form.

## How is it tested?
- `tests/designer_blocks_bookshop_test.php` through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed or status colour, `opacity-*`, `rounded-pill`, `ps-` or `bk-` class, `{var}` filled, no year or month, entrances kept.
- Then four covers and three talkers, the dropped letter and the facts, no outline button or small primary text on the grey band, four weeks and one "This week"; the hidden numbers read from the file; the rules through `_pg_designer_block_css_parse()` with theme variables and no hex or rgb.
- Sandbox (bookshop-1): the three blocks drawn into the home preview in pine, ink-sand, forest × corporate, paper × light, dark at 1440 and 390 px; `pg_contrast.js` found no text under its minimum and no sideways scroll.

Related: docs/memory/designer/design-template-bookshop-theme.md, docs/memory/designer/designer-blocks-store.md
