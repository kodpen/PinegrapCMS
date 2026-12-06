---
name: design-template-portfolio-pages
description: Portfolio template 1.0.5 (portfolio-2): the home on the Studio Hero and a case study, the case study page and the brief's next steps on the block's numbered list, figures that count, motion, what stayed, the theme check, the test
---

## What does the home hold since 1.0.5?
- Studio Hero (`$studio_hero` in `pages_public.php`, label "Portfolio Hero"): the role as eyebrow, the `h1`, the bio, See my work and Start a Project, three kinds of work; beside them Harbour Roasters' shop in a browser window, the same site on a phone and the Next opening card (`$designer['available']` as its last line). Words rise on load, then browser, phone and card come in one after another. It keeps the `pdp-hero` wash.
- Then the client names, the Case Study (`$case_study('harbour')`, label "Portfolio (Case Study)": the sample project's challenge, approach and results as the numbered parts, three figures, four deliverables, Start a project like this with `?type=` and All Work), the featured work widget, services, the way of working, the figures, the packages, client quotes with `google_reviews`, the Journal and the brief band.
- Gone: the green availability pill (the card says it).

## Which pages changed, and how?
- Figures (home, about): the general Stats: Counter structure, label "Stats (Counter)", each number with the `count` effect; the markup holds the real figure.
- The case study page (`project_detail` in `work.php`): header fades in; the cover in a browser window (`$browser` in `parts.php` with `$record`: picture bound to `cover`, address to `url`, the window `pg-hide-if-empty` judged by the frame); the two other pictures under it; beside it `ol.pg-portfolio-phases` with The challenge, The approach, The results (`h2`, each `li` `pg-hide-if-empty`), then the facts card and its two buttons.
- Work: the filter bar fades in; every list card (work, home, More work) rises as it is seen. The `?category=` links and the list's filter are unchanged.
- Brief: "What happens next" is an `ol.pg-portfolio-phases` that rises, the "Rather talk first?" card fades in. Services, process, about: card rows rise, headings fade; the follow-a-brief icon scales in.
- Motion only from `props._fx` (`$fx`, `$rise`, `$fade_in`, `$count` in `parts.php`), never template JavaScript.

## What stayed?
- The Projects collection and its samples, the Project Briefs form with files, statuses and comment threads, the newsletter, every widget, binding and link. Installed designs are unchanged.
- The block rules ship through `pg_design_template_user_styles(array('portfolio-studio', 'portfolio-case'), $portfolio_css)`. `style_designer_blocks_portfolio.js` was not changed; no block was added.

## What was opened?
- Sandbox `design_preview.php?template=pinegrap-portfolio&page=<key>&look=<look>&palette=<palette>`: home, services, process, about, faq, work, brief, project in deep-teal, warm-mono, graphite × bold, layered × light, dark (`data-bs-theme` and `prefers-color-scheme`) × 1440, 390 px, reduced motion, `pg_contrast.js` over `main`.
- 168 loads of the seven drawn pages: no text under its minimum, no sideways scroll, no PHP warning, no page error; no fixed colour needed a fix. `project` is not drawn by the preview (its own "cannot be previewed" page), so the record page was checked by its test only. The sample portraits (`$portrait`, placehold.co greys) stay: a picture, not a theme colour.

## Which test covers it?
- `test_portfolio_pages_on_the_portfolio_blocks` in `tests/design_template_portfolio_assembly_test.php`.

Related: docs/memory/designer/design-template-portfolio.md, docs/memory/designer/designer-blocks-portfolio.md, docs/memory/designer/design-template-portfolio-theme.md
