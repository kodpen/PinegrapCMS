---
name: design-template-portfolio-theme
description: Portfolio template 1.0.4 (portfolio-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the test
---

## What was fixed?
- The second colour's links on a grey section (`bg-body-tertiary`: the page header's breadcrumb Homepage, a comment card's Share and Edit) read 4.22:1 in Warm Mono, light. The template's User Styles rule `.bg-body-tertiary .link-secondary{color:var(--bs-secondary-color)!important}` was dark-only; the same rule without the theme now stands beside it (the dark one is pinned by `test_design_template_fit_pz_dark_grey_sections`).
- The services page's packages note was `alert alert-light border`: Bootstrap's light tone, whatever the palette. Now `alert bg-body text-body border`.

## What keeps a fixed colour, and why?
- The account bar's green dot: green means "taking projects". The home hero's green availability pill left in 1.0.5: the hero's Next opening card (`bg-body text-body border`) says it. The rating stars keep `text-warning`, with the rating in words; a comment's status `text-danger-emphasis`. The e-mail pages keep their inline zinc greys: a mail client reads no theme.
- The buttons' `rounded-pill` stays: a shape, not a colour; both looks (bold, layered) were drawn with it and nothing failed.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-portfolio&page=<key>&look=<look>&palette=<palette>`, dark by `data-bs-theme` and `prefers-color-scheme`, reduced motion: home, services, process, about, faq, work, brief, privacy, contact, newsletter, blog, search, and the two `portfolio-` blocks drawn into the home preview, each in deep-teal, warm-mono, graphite × bold, layered × light, dark at 1440 and 390 px, scanned with `pg_contrast.js`.
- Before: only the breadcrumb (44 page views, all Warm Mono light). After: no text under its minimum, no sideways scroll, no PHP warning, no page error.
- Not drawn by the preview: the comment threads (no sample comment) and the record pages (`project`, `brief_view`).

## Which test covers it?
- `test_portfolio_assembly_follows_the_theme` in `tests/design_template_portfolio_assembly_test.php`.

Related: docs/memory/designer/design-template-portfolio.md, docs/memory/designer/design-template-theme-colours.md
