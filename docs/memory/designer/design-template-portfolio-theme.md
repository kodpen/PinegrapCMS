---
name: design-template-portfolio-theme
description: Portfolio template 1.0.4 and 1.0.6 (fonts under its own look only, no pill buttons or badges, frameless work cards): what follows the palette and the look, fixed colours, what was opened
---

## What was fixed?
- The second colour's links on a grey section (`bg-body-tertiary`: the page header's breadcrumb Homepage, a comment card's Share and Edit) read 4.22:1 in Warm Mono, light. The template's User Styles rule `.bg-body-tertiary .link-secondary{color:var(--bs-secondary-color)!important}` was dark-only; the same rule without the theme now stands beside it (the dark one is pinned by `test_design_template_fit_pz_dark_grey_sections`).
- The services page's packages note was `alert alert-light border`: Bootstrap's light tone, whatever the palette. Now `alert bg-body text-body border`.

## What did the second round change (1.0.6)?
- Its fonts and heading tokens (`--pg-font-heading`, `--pg-font-body`, weights, tracking) are declared only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). Inter is loaded up to 800: Layered and Pill set 700 and 800, which fell back to 600.
- No `btn` or `badge` node keeps `rounded-pill`: the look's `--pg-radius-*` gives the corner. It left the look-wins test's pending list.
- Filled cards lost `border-0` (`card shadow-sm`): the look draws the edge, so under Paper in the dark theme a card no longer melts into the page.
- A solid button on a dark ground keeps an edge mixed from its own text colour (`[data-bs-theme=dark] :is(.btn-primary,.btn-secondary)`): several palettes' colours are as dark as the ground.
- The work cards are frameless, but took the look's card shadow round their text (Bold's hard black edge ran along the summary): the card is `shadow-none`, its picture frame `shadow-sm`.
- The brief band is 7 and 5 columns, so its two ways on share one row in every look; the case study's three figures start on one line whatever their labels' length.
- Sample portraits went from `e2e8f0/1e293b` to the neutral `f1f5f9/334155`.

## What keeps a fixed colour, and why?
- The account bar's green dot: green means "taking projects". The home hero's green availability pill left in 1.0.5: the hero's Next opening card (`bg-body text-body border`) says it. The rating stars keep `text-warning`, with the rating in words; a comment's status `text-danger-emphasis`. The e-mail pages keep their inline zinc greys: a mail client reads no theme.
- The e-mail button has a 6 px corner (1.0.6; it was a pill).

## What was opened for 1.0.4?
- Sandbox, `design_preview.php?template=pinegrap-portfolio&page=<key>&look=<look>&palette=<palette>`, dark by `data-bs-theme` and `prefers-color-scheme`, reduced motion: home, services, process, about, faq, work, brief, privacy, contact, newsletter, blog, search, each in deep-teal, warm-mono, graphite × bold, layered × light, dark at 1440 and 390 px, scanned with `pg_contrast.js`.
- Before: only the breadcrumb (44 page views, all Warm Mono light). After: no text under its minimum, no sideways scroll, no PHP warning, no page error.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in deep-teal, warm-mono, graphite × bold, layered, paper × light, dark at 1440 px and in the first palette at 390 px, scanned with `pg_contrast.js` (840 views): no text under its minimum, no sideways scroll, no clipped or broken button, no script error. A scan does not see text on a picture or a gradient.
- By eye: every page once at 1440 px under Paper, the home in all three looks, a few pages at 390 px. Pages whose widget layout only the editor builds (sign-in, password, profile, address book) show no widget there.

## Which tests cover it?
- `test_portfolio_assembly_follows_the_theme` in `tests/design_template_portfolio_assembly_test.php`; `tests/design_template_card_edges_test.php`.

Related: docs/memory/designer/design-template-portfolio.md, docs/memory/designer/design-template-theme-colours.md
