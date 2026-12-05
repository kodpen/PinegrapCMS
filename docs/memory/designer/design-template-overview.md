---
name: design-template-overview
description: Start file for the design-template(s)-* files: the Choose a Template catalog, Use This Template, a template file, its own look rule, rows and standard pages, and each template's file
---

## What is a design template?
- A ready site (pages, widgets, shared parts, folders, forms, samples, a catalog with the shop) in `includes/design_templates/<id>.php` (`pinegrap-<name>`, `hello-pinegrap`), often a folder too. "Choose a Template" lists them with a live picture; "Use This Template" opens one as unsaved tabs; Publish saves it.
- "Turn this design into a template" (designs list, Settings > General) keeps a design as `custom-<n>`.

## Which decisions bind it?
- Its own look (owner, 2026-11-07, `workflow/decisions-made-product-37.md`): `design-template-own-look.md` (a key rule); the block families: `designer-blocks-overview.md`.
- Template plans are paused but for the owner's lines: `workflow/coordinator-no-plans.md`, `workflow/design-template-owner-line.md`.
- Threads, events, testimonials (`decisions-made-product-16.md`): `design-template-threads.md`, `-shop-comments.md`, `-newsroom-comments.md`. Pictures (`decisions-made-product-35.md`): `design-live-pictures.md`.
- News, Magazine (owner, 2026-10-22): `design-templates-newsroom.md`. Others: `[decision: …]` in `INDEX.md`.

## Which file holds what?
- The file's keys, placeholders (`_pg_tpl_fill()`), `requires`, starter widgets, shared parts, folders, comments: `design-templates-file-format.md`.
- Catalog, fees, contact groups, the suggested look and the drawing: `design-templates-catalog-and-look.md`; form fees: `design-template-form-fees.md`.
- Rows made on opening, discarded, reused: `design-templates-rows.md`.
- Pages every template has (account, inbox, staff, blog, search, e-mails), samples: `design-templates-standard-pages.md`.
- Made from a design: `design-templates-from-design.md`; at setup: `platform/design-template-install-at-setup.md`.
- What Publish switches on and sets up, what Delete takes, what is open: `design-template-install-gaps.md`; a later feature added to a template: `-refresh-rules.md`.
- For every template: comment labels (`design-template-comment-labels.md`), blog cover (`-blog-cover.md`), text colours (`-text-contrast.md`), header width, image sizes, tints (`-fit.md`).

## Which file is each template's?
- `design-template-<name>.md`: appstudio, architecture, bakery, boutique, brewery, campsite, carrental, charity, cityhall, construction, courses, coworking, dealership, drivingschool, events, ferry, filmstudio, florist, forum, gallery, gym, hello, homeservices, hotel, launch, law, library;
  magazine, marina, market, museum, music, news, pharmacy, photo, planetarium, podcast, portfolio, realestate, recruitment, restaurant, salon, school, skiresort, social, sportsclub, theatre, travel, veterinary, wedding, zoo.
- Cafe and Clinic: `design-template-cafe.md`; Bookshop: `-bookshop.md`, `-bookshop-events.md`.
- Pages on a block family (`design-template-<name>-pages.md` or `-home`): architecture, campsite, carrental, cityhall, construction, coworking, drivingschool, events, ferry, florist, gym, hotel, launch, marina, museum, music, pharmacy, photo, school, sportsclub, travel, wedding.
- More topics: forum (`-blog`, `-decisions`, `-layout`, `-moderation`, `-private-threads`, `-replies`), magazine (`-a11y`, `-issues`, `-layout`, `-publishing`), news (`-layout`, `-publishing`), events and salon (`-words`).
- Store, Playground: only in the shared files.

## How is a new template added?
1. Its plan starts with the block family, then the pages (`design-template-own-look.md`); while the pause holds, none is started.
2. Write the file to `design-templates-file-format.md`, the standard pages and e-mails to `design-templates-standard-pages.md`, its `palettes` and `looks` a new line of `design-template-theme-suggestions.md`, every text through `lang()`.
3. Tests `tests/design_template_<name>_*_test.php` (account, public, standard…) beside the shared ones.
4. Write `design-template-<name>.md` and add the name here.
