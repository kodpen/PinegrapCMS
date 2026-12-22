---
name: design-template-realestate-theme
description: Real Estate template 1.1.1 and 1.2.2 (fonts under its own look only, no pill badges, card edges from the look): what follows the palette and the look, fixed colours, what was opened
---

## What was fixed?
- 20 buttons lost `rounded-pill` (the filter and type chips, the comment and request Send buttons, the account and staff buttons, the request pages' links, the AI summary): the look gives the corner, so Layered and Modern Sharp now differ.
- Sample portraits went from the Ocean palette's teal `ccfbf1/115e59` to the neutral `f1f5f9/334155`: under Nordic or Clay Sky they stood out.
- The page header's breadcrumb Homepage link was `link-secondary`, now `link-body-emphasis`, as in the other polished templates.
- The notes on the agents page and the new listing page were `alert alert-light border` (Bootstrap's fixed grey), now `alert alert-secondary`, the palette's second colour.

## What did the second round change (1.2.2)?
- Its fonts and heading tokens (`--pg-font-heading`, `--pg-font-body`, weights, tracking) are declared only under `[data-pg-look="modern-sharp"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). Inter is loaded up to 800: Layered and Pill set 700 and 800, which fell back to 600.
- No `btn` or `badge` node keeps `rounded-pill`: the look's `--pg-radius-*` gives the corner. It left the look-wins test's pending list.
- Filled cards lost `border-0` (`card shadow-sm`): the look draws the edge, so under Paper in the dark theme a card no longer melts into the page.
- A solid button on a dark ground keeps an edge mixed from its own text colour (`[data-bs-theme=dark] :is(.btn-primary,.btn-secondary)`): several palettes' colours are as dark as the ground.

## What keeps a fixed colour, and why?
- The rating stars keep `text-warning`, with the rating in words. The e-mail pages keep their inline teal: a mail client reads no theme.

## What was opened for 1.1.1?
- Sandbox, `design_preview.php?template=pinegrap-realestate&page=<key>&look=<look>&palette=<palette>`, dark by `data-bs-theme` on `<html>`, reduced motion: home, listings, buy, neighbourhoods, area_seafront, agents, services, about, faq, guide, viewing, valuation, contact, blog, newsletter, privacy, search (17 pages).
- Each in nordic, clay-sky, ocean × modern-sharp, layered × light, dark at 1440 and 390 px (408 loads), scanned with `pg_contrast.js`: nothing under its minimum, no sideways scroll, no PHP warning, no script error.
- `listing` (the record view) cannot be drawn by the preview: it answers 404.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in nordic, clay-sky, ocean × modern-sharp, layered, pill × light, dark at 1440 px and in the first palette at 390 px, scanned with `pg_contrast.js` (1,200 views): no text under its minimum, no sideways scroll, no clipped or broken button, no script error. A scan does not see text on a picture or a gradient.
- By eye: every page once at 1440 px under Pill, the home in all three looks, a few pages at 390 px. Pages whose widget layout only the editor builds (sign-in, password, profile, address book, the booking slots) show no widget there.

## Which tests cover it?
- `test_realestate_assembly_follows_the_theme` in `tests/design_template_realestate_assembly_test.php`; `tests/design_template_card_edges_test.php` (badge corners, card edges, button edge, weights, neutral samples).

Related: docs/memory/designer/design-template-realestate.md, docs/memory/designer/design-template-theme-colours.md
