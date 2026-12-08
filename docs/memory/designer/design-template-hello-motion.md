---
name: design-template-hello-motion
description: Hello 2.7.0 polish: home feature tiles on the Bento: Features structure, quiet motion on home, about and services, colours fixed for dark mode
---

## Which palette blocks does Hello place since 2.7.0?
- Reused, none added: Bento: Features (`bento-features`) as the home page's Features section. It is drawn by the PHP tree (`$tile()`) with its own content: a wide tile (`text-bg-primary`, link Our Services), a stat tile ("3": everybody, signed-in visitors, staff), an icon tile (conversations, link Write to Us) and a picture tile (fits every screen). The block's dark tile is left out (it forces `data-bs-theme="dark"`).
- The figure is `text-primary-emphasis`, not the block's `text-primary`: on `bg-body-tertiary` the primary is not readable ([[design-template-text-contrast]]).
- The picture is 1200×450 (8:3), not 16:9: a 16:9 picture made its row twice as tall as the icon tile's text. Its plain `w-100 h-auto` needs no block rule, so Hello still ships no User Styles.

## Where does it move?
- `props._fx` only, on the open pages: home, about, services. The hero's container fades in on load. These fade in on view: the How we help picture, the FAQ, the posts (a plain `div` around the widget, named Posts), About's story row and its team (`div` named Team). These rows rise card after card (`slide-up`, stagger 90): the feature tiles, testimonials, values, the timeline and the two rows of the services page.
- Count up only on amounts: 12+, 350+, %98 and About's 24, 350+, 12. The year 2015 and 24/7 stay as written.
- Never on a `shared_ref` (widget or shared part). The account, shop, staff, blog, search and e-mail pages and every widget tree stay still.

## Which colours were fixed for the theme?
- Measured with `pg_contrast.js` on a sandbox: Bootstrap's own palette (no palette) in dark mode put `text-primary` text at 3.43:1. Eyebrows (Why us, References, Questions, Our story, Our journey), the post card's Read More, the search result's section label → `text-primary-emphasis`; the search result's address `text-success` → `text-success-emphasis`.
- `link-secondary` is a fixed grey (3.29:1 in dark): the footer links → `link-body-emphasis`; the comment thread's Share and Edit → `text-body-secondary`, Reply `link-primary` → `text-primary-emphasis`.
- The FAQ's Write to Us outline button → `btn-secondary`; the login region's Log In outline button → `btn-secondary`.
- The e-mail pages keep their fixed light colours ([[design-template-mail-frame-light]]).

## What else changed?
- Services: a visually hidden `h2` What we do comes before the h3 cards, so the outline does not jump from the h1.

## How is it tested?
- `tests/design_template_hello_motion_test.php`: the version, every `_fx` kept by `pg_fx_normalize()`, no motion on a widget node or a still page, the hero on load, counts only on amounts, the tiles' order, widths, theme classes and one h2, and the services outline.
