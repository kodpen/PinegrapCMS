---
name: design-template-realestate-theme
description: Real Estate template 1.1.1 (realestate-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the tests
---

## What was fixed?
- 20 buttons lost `rounded-pill` (the filter and type chips, the comment and request Send buttons, the account and staff buttons, the request pages' links, the AI summary): the look gives the corner, so Layered and Modern Sharp now differ. Badges keep their pill.
- Sample portraits went from the Ocean palette's teal `ccfbf1/115e59` to the neutral `f1f5f9/334155`: under Nordic or Clay Sky they stood out.
- The page header's breadcrumb Homepage link was `link-secondary`, now `link-body-emphasis`, as in the other polished templates.
- The notes on the agents page and the new listing page were `alert alert-light border` (Bootstrap's fixed grey), now `alert alert-secondary`, the palette's second colour.

## What keeps a fixed colour, and why?
- The rating stars keep `text-warning`, with the rating in words. The e-mail pages keep their inline teal: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-realestate&page=<key>&look=<look>&palette=<palette>`, dark by `data-bs-theme` on `<html>`, reduced motion: home, listings, buy, neighbourhoods, area_seafront, agents, services, about, faq, guide, viewing, valuation, contact, blog, newsletter, privacy, search (17 pages).
- Each in nordic, clay-sky, ocean × modern-sharp, layered × light, dark at 1440 and 390 px (408 loads), scanned with `pg_contrast.js`: nothing under its minimum, no sideways scroll, no PHP warning, no script error.
- `listing` (the record view) cannot be drawn by the preview: it answers 404.

## Which tests cover it?
- `test_realestate_assembly_follows_the_theme` in `tests/design_template_realestate_assembly_test.php`.

Related: docs/memory/designer/design-template-realestate.md, docs/memory/designer/design-template-theme-colours.md
