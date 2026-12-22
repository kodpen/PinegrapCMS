---
name: design-template-recruitment-theme
description: Recruitment Agency template 2.0.1: fonts and title weights only under its own look (modern-soft), corners, card lines and shadows from the look; what keeps a fixed colour
---

## What did 2.0.1 change?
- Its fonts and heading tokens stand only under `[data-pg-look="modern-soft"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants ([[design-template-look-wins]]); so do the weights and tracking drawn for them (`h1` to `h6`, `prc-display`, `prc-brand`). A title carries no `fw-bold` / `fw-semibold`: any other look gives its own weight.
- Inter also loads 700 and 800: Pill, Layered and Paper set their titles in it or use its bold, and with 600 as the heaviest the hero lost its weight.
- No `btn` or `badge` keeps `rounded-pill` (20 places: the sector and city chips, the step numbers, the comment and AI buttons).
- White cards lost `border-0 shadow-sm`: the line and the shadow are the look's. Under Paper, which has no shadow, they had no edge at all on a white page.
- Notes were `alert-secondary`, a dirty grey slab where the second colour is near black: now `alert bg-body-tertiary border`. The breadcrumb's Homepage link is `link-body-emphasis`, not the second hue.
- The record data's sample portraits went from emerald to the neutral `f1f5f9/334155`; the pages' own people are initials badges in the palette's tint ([[design-template-recruitment-pages]]).

## What keeps a fixed colour, and why?
- Rating stars (`text-warning`, with the rating in words), the comment status, the Sent and New Account alerts, and the e-mail pages' inline colours: a status, or a mail client that reads no theme.

## What was opened?
- Sandbox, every page but the e-mails drawn from the template file with the site's stylesheets and `data-pg-look` set, in clay-sky, royal, emerald x modern-soft, pill, paper and no look x light, dark at 1440 px (1st palette, light, at 390 px), scanned with `pg_contrast.js` for contrast and for sideways scroll: clean. Read by eye: every public page in two looks, home and inner pages at 390 px.

## What did 2.0.2 correct (#17763)?
- The cities page's address is translated (`lang('our-cities')`). Turkish: "A question for our team?", notice period Immediately and "Service needed" have keys of their own (the shared ones read as an estate agent's, "Şu an müsait" and "Servis"); the figure 2,400+ passes `lang()`. Test: `test_recruitment_turkish_words_of_the_agency`.

## Which tests cover it?
- `tests/design_template_look_type_test.php` (weights, cards, titles, notes) and `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-recruitment.md, docs/memory/designer/design-template-look-wins.md
