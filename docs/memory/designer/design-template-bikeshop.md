---
name: design-template-bikeshop
description: Bike Shop template (pinegrap-bikeshop, 1.0.0): a bike shop with a workshop; order 147, its parts, what it reuses and does not build, look, fonts and colours
---

## What is it?
- `includes/design_templates/pinegrap-bikeshop.php`, order 147, icon `bi-bicycle`: a bicycle shop with a repair workshop. Home, Workshop, Sizes, Bike Fit, Group Rides, Bikes and Parts (shop), service and fit requests, about, News, contact, sign-in, My Account, staff area.
- Parts in `pinegrap-bikeshop/`, included in one scope: `parts.php`, `cards.php`, `mail.php`, then `pages_public.php`, `requests.php`, `rides.php`, `shop.php`, `standard.php`, `account.php` last ([[design-template-skeleton]]). The main file merges their pages and widgets and marks the contact page's search sections (`contact-details`, `inbox-note`); the parts mark their own (`bikeshop-…` ids).
- Folders `root`, `public`, `registration`, `private`; contact group `newsletter` (subscription); `features` commerce, forms; `signature_pages` workshop, sizes, fit, rides; `booking`: the three fit packages (60, 150, 30 minutes) at parts.php's USD prices, Tuesday to Saturday 10:00 to 17:00 (Saturday to 16:00).

## What does it reuse, and not build?
- Bikes, parts, accessories and workshop vouchers are the catalog (`BKS-BIKE-`, `-PART-`, `-ACC-`, `-GIFT-`), one product per item, the featured bikes first in the Bikes group. Prices on public pages come from parts.php's tables (`$money()`).
- How a bike's frame sizes, the shop cards and the shop-off home work: [[design-template-bikeshop-shop]].
- A repair and a fit are requests, never bookings (job `?job=`, bike `?bike=`, fit `?fit=`, office-only status, messages as the page's comments, `submitter_only`); `book_online` places the booking widget beside the fit request. Group rides are a dated collection (`?pace=`); never `?view=` ([[design-template-hotel]]).
- The workshop's load is words the staff edit in the `bikeshop-workshop` block ([[designer-blocks-bikeshop]]), no live queue. Not built: repair tracking by SMS, a frame size calculator, hire, trade-in, finance in the cart, GPX routes or maps, ride sign-up with a capacity, a service history per frame number.

## What is its look?
- `looks` technical, layered; `palettes` terracotta, warm-mono, amber (`look` technical, `palette` amber). Fonts Saira Condensed (headings) and Schibsted Grotesk (body), declared only under `[data-pg-look="technical"]` and `[data-pg-look=""]` ([[design-template-look-wins]]).
- User Styles: the `pbs-` rules (`pbs-bench-shop`, `pbs-brand`, `pbs-card-text`, `pbs-display`, `pbs-eyebrow`, `pbs-hero`, `pbs-mark`, `pbs-price`, `pbs-ride`, `pbs-workbench`) after the block rules `pg-bike-num`, `pg-bike-key`.

## What do the Bike Fit and Frame Sizes pictures show?
- The template's own inline SVG drawings (`$fit_drawing`, `$frame_drawing` in pages_public.php, content type `svg`, fading in on view): lines in `currentColor`, marks on `var(--bs-primary)` with `--pg-on-primary`, so every palette and theme. The fit drawing carries the points 1 to 5 of the list, the frame drawing A to D of the size table; the legend explains all four (stack, reach, seat tube, top tube).
- Before #17103 sample photos stood there under captions naming numbers and letters they did not carry, and the legend explained A and B only. The News pictures and the icon tiles stay sample pictures.
- No `rounded-0` on a button: the look gives the corner. Ink buttons and badges are the secondary classes beside the rust primary; the footer is a dark band (`bg-body text-body`, `data-bs-theme="dark"`) ([[design-template-theme-colours]]).

## How is it tested?
- Its guard tests, the home's bikes listing and its shared lists: [[design-template-bikeshop-tests]].

Related: docs/memory/designer/design-template-bikeshop-shop.md, docs/memory/designer/design-template-bikeshop-tests.md, docs/memory/designer/design-template-bikeshop-account.md, docs/memory/designer/designer-blocks-bikeshop.md, docs/memory/designer/design-template-guards.md
