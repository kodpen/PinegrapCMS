---
name: designer-blocks-portfolio
description: The Portfolio block family (portfolio- prefix, own palette group): studio hero with browser, phone and next-opening card, case study; general blocks placed instead; rules, test
---

## Where does it live?
- `assets/js/style_designer_blocks_portfolio.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `portfolio-`, palette group "Portfolio" (`bi-vector-pen`). Built in the Portfolio template's polishing round (`plans/design-template-own-looks-order.md`, `portfolio-1`, PR #14086). The template's pages place them from `portfolio-2`.

## Which blocks does it hold?
- `portfolio-studio` (Portfolio: Studio Hero): eyebrow, `h1`, lead, See my work (`btn-primary`) and Start a Project (`btn-outline-secondary`), three kinds of work; beside it a site in a browser window (`pg-portfolio-browser`), the same site on a phone over its lower right corner (`pg-portfolio-phone`) and the card "Next opening" (`h2`, `pg-portfolio-slot`, `bg-body text-body border`). Text, browser, phone and card enter on load, one after another.
- The card sits under the pictures below 992 px and hangs over the left edge from 992 px. The phone's frame is `--bs-emphasis-color`, its shape `--bs-aspect-ratio: 177.78%` on `.ratio` (Bootstrap has no 9x16 class).
- `portfolio-case` (Portfolio: Case Study): header on `bg-body-tertiary` (eyebrow in `text-body-secondary`), `h2` the project, lead; the site in a browser window with four deliverables as `badge bg-body text-body border`; beside it an `ol.pg-portfolio-phases` (Challenge, The approach, Result, each `h3`, numbered 01 to 03 by a CSS counter in `--bs-primary-text-emphasis`).
- Then a `dl.pg-portfolio-results` of three figures (value in `dd` drawn above its `dt`), Read the case study and All work. Header fades, browser and story rise on view (stagger 120).
- The browser bar (three `pg-portfolio-dot`, the address `pg-portfolio-url`) is `aria-hidden`: decoration; the picture's `alt` names the site.

## Why are these not reused blocks?
- The hero is not `appstudio-hero` (a dark band over three phones), `hero-split` (one picture) or `showcase-floating` (a checklist band): it shows one site on two screens and when the next project can start. The case study is not `architecture-sheet` (a photograph with facts on hairlines and credits) nor `photo-shot` (camera settings): it tells a project in three numbered parts with the figures it moved.

## Which general blocks does a portfolio site place instead?
- Services `services-icon-cards`; packages `pricing-tiers`; way of working `steps-numbered` / `timeline-horizontal`; clients `logos-divider` / `logos-grid`; figures `stats-counter`; work grid `image-grid` / `bento-gallery`; quotes `testimonial-grid`; questions `faq-accordion`; call band `cta-simple`. None was extended.

## What do its texts follow?
- "Approach" reads "Yaklaşma" and "Page load" "Sayfa yüklenince" in the shared keys, so the parts are "The approach" (Yaklaşım) and the figure "Page load time" (Sayfa yüklenme süresi).

## How is it tested?
- `tests/designer_blocks_test.php` checks the file like every family file; `tests/designer_blocks_portfolio_test.php` runs it through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, status yellow, `rounded-pill` or `pdp-` class, `{var}` filled, no year or month, entrances kept by `_sdFxNormalize()`.
- Then the hero's `h1` then the card's `h2`, three dots, the case study's three `h3` parts, four deliverables, the hidden bar and the phone's ratio read from the file, the rules through `_pg_designer_block_css_parse()`, each colouring with a theme variable and no hex.
- On the sandbox (portfolio-1) both blocks were drawn into the template's home preview in deep-teal, warm-mono and graphite, bold and layered, light and dark, at 1440 and 390 px; `pg_contrast.js` found no text under its minimum.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-portfolio.md, docs/memory/designer/designer-blocks-general.md
