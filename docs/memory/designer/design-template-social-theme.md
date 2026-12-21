---
name: design-template-social-theme
description: Social Community template's psc- look, and 1.0.3 (social-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the tests
---

## What is the psc- look?
- `psc-brand`, `psc-eyebrow`, `psc-search` (width cap), `psc-avatar`/`-lg`, `psc-thumb`, `psc-post` (feed card width cap), `psc-band` (token tint), `psc-lift`; no motion under `prefers-reduced-motion`. Fonts Figtree (headings) and Inter (body). Field ids `sc-`.

## What was fixed?
- 1.0.4: the photo grids use the family tile and count chip; the `psc-tile` rules were removed ([[design-template-social-pages]]).
- 48 buttons lost `rounded-pill` (header and join band calls, account and staff buttons, topic and people filters, comment Send, Edit, the report pages' links, the standard pages' buttons): the look gives the corner, so Modern Soft and Pill now differ. Badges lost it in 1.0.5: the topic, step numbers, comment badges, Staff and Staff only, the report statuses.
- The page header's breadcrumb Homepage link was `link-secondary`, now `link-body-emphasis`, as in the other polished templates.
- 1.0.5: its fonts and heading tokens (Figtree, Inter, weights, tracking) are declared only under `[data-pg-look="modern-soft"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- 1.0.5: the search box lost `rounded-start-pill` / `rounded-end-pill`. Its hidden label stands before the `input-group`: as the group's first child it squares the field's start corner.

## What keeps a fixed colour, and why?
- The footer keeps `data-bs-theme="dark"`: a dark band in both modes, its colours still the palette's dark ones.
- The comment stars keep `text-warning`, with the rating in words. The e-mail pages keep their inline colours: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-social&page=<key>&look=<look>&palette=<palette>`, dark by `data-bs-theme` on `<html>`, reduced motion: home, topics, about, guidelines, faq, help, privacy, terms, explore, people, contact, newsletter, blog, search (every page the preview draws).
- Each in berry, plum, lavender × modern-soft, pill × light, dark at 1440 and 390 px (336 loads), scanned with `pg_contrast.js`: nothing under its minimum, no sideways scroll, no PHP warning, no script error.

## Which tests cover it?
- `test_social_assembly_follows_the_theme` in `tests/design_template_social_assembly_test.php`.

Related: docs/memory/designer/design-template-social.md, docs/memory/designer/design-template-theme-colours.md
