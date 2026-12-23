---
name: dark-device-visitor-hunt
description: Bug hunt of a visitor whose device is in dark mode (2026-12-23): site pages with a dark drawing, without one, with a theme switch; what was fixed, what reads clean, what was left
module: designer
---

## How was it walked?
- A sandbox with four designs from the templates (Store without a palette, Store with Minimal and Cobalt, News with the theme switch, Events), all following the system, and the classic starter site. The browser reported a dark device; every page's text, icons and field edges were measured (4.5:1, a control 3:1), signed out and as a member, up to a placed order.

## What was fixed? (#18819)
- Card fields: Stripe draws its labels in a frame of its own, near black on nothing. On a dark part of the page `assets/js/payment_hosted.js` asks for Stripe's `night` theme (`onDark()`: the nearest `data-bs-theme`), and changes it when the visitor switches.
- A reduced price read 3.4:1 and the struck price 2.78:1, an order's timeline dates 3.29:1; a liked comment took the bare palette colour, near black in Onyx. The four are variables in `pg_carousel_layout.css` (`--pg-price-now`, `--pg-price-was`, `--pg-order-date`, `--pg-liked`), set in `@media screen` for dark and for light: paper and a light section keep the light colours.
- Print: `site-printed-pages.md`.
- A warning on a site page took its ink from the cookie of the panel's theme: staff with a dark panel read 1.8:1 on a light site. `liveform::get_warnings()` takes `--bs-warning-text-emphasis`, which follows the page.
- A page with a theme switch, no colour mode and a browser that refuses storage was painted light first: `design-colour-mode.md`.

## How does a new fixed colour on a site page follow dark mode?
- As a variable with the light colour as its fallback, set in the block "Text colours in dark mode" of `pg_carousel_layout.css`; a colour from Bootstrap's `*-text-emphasis` follows the palette too.

## What reads clean?
- Header, product lists, product page and its tabs, cart, checkout with its errors, order view, My Account and its pages, sign-in, registration with every error, calendar, search, contact forms, blog, cookie notice and its settings, the map with its popup and credit, not-found page.
- The pages an e-mail's link opens, with an unknown link: they wear the site's design or the panel's frame, dark in both.
- The visitor's choice holds after a reload, on the next page and with Back.

## What was left?
- Without a palette, Bootstrap's own `text-primary`, `text-danger` and `text-success` read 3.4:1 on a dark page: Remove and Discount in the cart, the star of a required field, Sign out of all devices (#18835). With a palette `text-primary` and, through `themes/bridge.css`, `text-danger` read well.
- Bootstrap's field edge is 1.9:1 in dark mode and 1.5:1 in light mode, in every design.

Related: docs/memory/designer/design-theme-dark-lines.md, docs/memory/designer/designer-blocks-small-primary-text.md
