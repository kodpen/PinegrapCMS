---
name: designer-blocks-charity
description: Charity block family (charity-, own group): appeal hero with progress and gift amounts, campaign cards with progress, gift amounts; blocks placed instead; test
---

## Where does it live?
- `assets/js/style_designer_blocks_charity.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `charity-`, rule classes `pg-charity-`, palette group "Charity" (`bi-heart`). Built in the Charity template's polishing round (`plans/design-template-own-looks-order.md`, `charity-1`, PR #14168); its pages place them since `charity-2` ([[design-template-charity-pages]]). The template's `pch-` look classes stay in its User Styles.

## Which blocks does it hold?
- `charity-appeal` (Charity: Appeal Hero): eyebrow (cause · place), `h1` campaign, lead and story; a gift card (`aside`, `h2` "Give to This Campaign"): raised "of a goal of" goal, a `progress.pg-charity-progress`, percent and donors, four amounts in `pg-charity-amounts` (`btn-outline-primary`, 2 across on a phone, 4 from 576 px), Donate `btn-primary`, a secure checkout note.
- Beside the appeal's text a 1:1 picture with a `figcaption.pg-charity-tag` (cause, place) on `--bs-body-bg`. Text rises on load, the card after, the picture fades in.
- `charity-campaigns` (Charity: Campaign Cards): on `bg-body-tertiary`, eyebrow `text-body-secondary`, `h2`, All Campaigns `btn-secondary`; three cards (16:9 picture, cause · place, `h3`, line, progress, raised and percent, "of a goal of", Give to This Campaign); the row rises on view (stagger 120).
- `charity-gifts` (Charity: Gift Amounts): `h2` "What your gift does", lead, Give another amount; four amount cards (`d-flex flex-column`, so the link sits at the foot: icon, `h3` amount, what it pays for, "Give $50"), the most given one with a `text-bg-primary` badge. Cards rise on view (stagger 100).
- A bar is a `<progress value max="100">` named by its campaign (`aria-label`), as the template's `pch-progress`: no inline width, exact percent.

## Why are these not reused blocks?
- `stats-progress` shows figures as bars, not a campaign with its goal and a way to give; `construction-progress` is a build's stages; `pricing-tiers` are plans with features, not amounts with what each pays for. The spending split stays `stats-progress`: a stacked bar would need a fixed width per part.

## Which general blocks does a charity site place instead?
- Impact figures `stats-counter`; spending `stats-progress`; causes `services-image-cards`; promises `services-icon-cards`; steps of a gift `steps-numbered`; team `team-grid`; events `events-list`; volunteer call `cta-inline`; questions `faq-accordion`; News `blog-grid`; newsletter `newsletter-inline`. None was extended.

## What do its texts follow?
- Sample campaigns, causes and gift texts are the template's, so their Turkish keys existed; amounts in US dollars, plain figures. "Charity" reads "Hayır Kurumu", so the labels do too.

## How is it tested?
- `tests/designer_blocks_charity_test.php` through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, status colour, `rounded-pill` or `pch-`/`ch-` class, `{var}` filled, no year or month, entrances kept; headings, one bar in the appeal and three in the cards, four amounts, one marked gift; the bar's attributes read from the file; the rules through `_pg_designer_block_css_parse()` with theme variables and no hex.
- On the sandbox (charity-1) the blocks were drawn in the home preview in rosewood, deep-teal, emerald × modern-soft, pill × light, dark at 1440 and 390 px: `pg_contrast.js` found no text under its minimum, no sideways scroll.

Related: docs/memory/designer/design-template-charity.md, docs/memory/designer/designer-blocks-general.md
