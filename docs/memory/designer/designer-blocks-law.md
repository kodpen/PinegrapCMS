---
name: designer-blocks-law
description: The Law Firm block family (law- prefix, own palette group): counsel hero, case results ledger, conflict check; general blocks placed instead; rules, test
---

## Where does it live?
- `assets/js/style_designer_blocks_law.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `law-`, palette group "Law Firm" (`bi-bank`), rule classes `pg-law-*`. Built in the Law Firm template's polishing round (`plans/design-template-own-looks-order.md`, `law-1`, PR #14065); usable by any firm, notary or legal adviser. The template's pages place it since `law-2` (1.3.0, [[design-template-law-pages]]).

## Which blocks does it hold?
- `law-counsel` (Law Firm: Counsel Hero): eyebrow, `h1`, lead, Book a Consultation (`btn-primary`) and Practice Areas (`btn-outline-secondary`), the not-legal-advice line; beside it the card `pg-law-brief` (`aside`, `h2` "Your first consultation"): free thirty minutes, a conflict check first, confidential from the first line, the fee in writing, and an urgent phone line. The card is ruled in the primary on its starting edge.
- `law-results` (Law Firm: Case Results): header with All results (`btn-outline-primary`), an `ol.pg-law-ledger` of four matters (area `pg-law-area`, `h3` matter, what was done, outcome `pg-law-outcome` with how long it took), three columns from 768 px; under it the note that past results promise nothing, `role="note"`.
- `law-conflict` (Law Firm: Conflict Check): on `bg-body-tertiary` (eyebrow in `text-body-secondary`), why the firm asks for the other side's name, Book a Consultation; beside it `ol.pg-law-checks`, three `h3` steps numbered by a CSS counter in a primary-ruled circle.
- Motion: one fade a block (the hero's card on load, the others on view), nothing else: a firm's page stays quiet ([[design-template-own-look]]). The test holds every entrance to `fade`.

## Why are these not reused blocks?
- The hero is not `hero-split` or `clinic-*`: its side is a list of promises a client gets before telling anything. The results are not `testimonial-*`, `features-list` or `timeline-*`: each row is area, matter, outcome and duration under a disclaimer a bar's advertising rules ask for. The conflict check is not `steps-numbered`: it explains one legal duty beside its three steps.

## Which general blocks does a law site place instead?
- Practice areas `services-icon-cards`; lawyers `team-profiles` / `team-grid`; how a matter goes `steps-numbered`; fees `pricing-tiers`; figures `stats-counter`; clients' words `testimonial-grid`; offices `locations-cards`, map `locations-map`; questions `faq-accordion`; call band `booking-cta` / `cta-inline`; insights `blog-grid`. None was extended.

## How is it tested?
- `tests/designer_blocks_test.php` checks the file like every family file; `tests/designer_blocks_law_test.php` runs it through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, `alert-light`, `rounded-pill` or `plw-`/`lw-` class, `{var}` filled, no year or month, entrances kept by `_sdFxNormalize()` and all fades.
- Then the hero's `h1` then `h2` and four promises; four matters with area and outcome and the note; three steps; the rules through `_pg_designer_block_css_parse()`, each colouring with a theme variable and no hex.
- On the sandbox (law-1) the three blocks were drawn inside the template's home preview in ink-sand, nordic and midnight, corporate and paper, light and dark, at 1440 and 390 px; `pg_contrast.js` found no text under its minimum.

Related: docs/memory/designer/design-template-own-look.md, docs/memory/designer/design-template-law.md, docs/memory/designer/designer-blocks-general.md
