---
name: design-template-bookshop-pages
description: Bookshop template 1.5.0 (bookshop-2): home on the staff picks and the first page, the book club reading along, motion on shop, product, events; what keeps a widget and stays still
---

## What does the home show? (1.5.0, bookshop-2)
- It opens on **Bookshop: Staff Picks** ([[designer-blocks-bookshop]]): eyebrow, the page's `h1`, lead; the book of the week on `text-bg-primary` (cover, badge, title, the note in `pg-bookshop-quote`, who picked it) fades in; three picks (Dotted Journal A5, Brush Pen Set, Letterpress Card Set) rise: the `home_picks` listing, each with its product's picture, description and page ([[design-template-home-own-prices]]).
- Then the category tiles (rise), Bestsellers, **Bookshop: First Page** (`#first-page`: cover over four facts, the opening page with the dropped letter, Find it in the shop and Reserve a copy, an outline on the page background), New arrivals, the gift card band, Stationery corner, events, Google reviews, blog. Every listing fades in from a plain wrapper.
- The other covers are the shelves' pictures (`{{product_group_image:<key>}}`). The book of the week is not in the catalogue, so no price and no basket button: the buttons open the Books shelf, and Read the first page opens `#first-page`.
- The old hero's `bg-body bg-opacity-10` box is gone with it.

## What does the Book Club page show?
- **Bookshop: Read Along** under the page header: the cover, "This month's pick", the next meeting on `bg-primary-subtle` with the sentence of [[design-template-bookshop-events]] (a weekday, no date), Join the book club (`#join`, the sign-up section) and Find it in the shop; beside it four weekly readings on a line that rise, week 2 "This week", numbers `aria-hidden`.
- How the club works (the search section `how-it-works`) is three steps on a line that rise; the FAQ and the sign-up form are unchanged.

## Where else is motion?
- Shop: the category links rise, the catalogue fades in. Product: reviews and questions fade in, the promises rise. Events: the list fades in, the two side boxes rise.
- Cart, checkout, order and the account pages stay still. Motion is only `props._fx` (`$fx`, `$rise`, `$fade_in`).

## Where do the rules come from?
- `pg_design_template_user_styles(array('bookshop-picks', 'bookshop-excerpt', 'bookshop-readalong'), $bookshop_css)`: the family file first, never a copy.

## How was it checked?
- `test_bookshop_pages_on_the_bookshop_blocks` and `test_bookshop_follows_the_theme` in `tests/design_template_bookshop_test.php`.
- Sandbox preview: home, events, book_club, about, contact, newsletter, blog, search in pine, ink-sand, forest × corporate, paper × light, dark at 1440 and 390 px (192 loads, reduced motion), `pg_contrast.js`: no text under its minimum, no sideways scroll, no PHP message. Shop and product answer 404 there.
- In Turkish "Jane Cooper" alone reads as the about page's team member while "by Jane Cooper" keeps the name: the facts' Author shows the other name (the same keys as the family block).

Related: docs/memory/designer/design-template-bookshop.md, docs/memory/designer/design-template-bookshop-theme.md
