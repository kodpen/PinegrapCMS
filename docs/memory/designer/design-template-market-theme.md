---
name: design-template-market-theme
description: Marketplace template 1.1.1 (market-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the tests
---

## What was fixed?
- 50 buttons lost `rounded-pill` (hero and maker band, the category and maker filter chips, the shop chips, the comment and request Send buttons, the `$submit` default, account, staff and inbox buttons, the request pages' links, the AI summary): the look gives the corner, so Organic and Pill now differ. Badges lost it in 1.2.1: the step numbers, the comment badges, Staff and Staff only, a maker's category, the request statuses.
- Sample portraits (`$member_portrait`, account.php) went from the Sunset palette's orange `ffedd5/c2410c` to the neutral `f1f5f9/334155`: under Pine they stood out.
- The page header's breadcrumb Homepage link was `link-secondary`, now `link-body-emphasis`, as in the other polished templates.
- 1.2.1: its fonts and heading tokens (Fraunces, DM Sans, weights, tracking) are declared only under `[data-pg-look="organic"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]).
- 1.2.1: the search box lost `rounded-start-pill` / `rounded-end-pill`. Its hidden label stands before the `input-group`: as the group's first child it squares the field's start corner.

## What keeps a fixed colour, and why?
- The rating stars of the comment threads and the gift guide keep `text-warning`, with the rating in words beside them. The e-mails keep their inline orange: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-market&page=<key>&look=<look>&palette=<palette>&still=1`, dark by `data-bs-theme` on `<html>`, reduced motion: home, categories, how_it_works, sell, about, faq, gift_guide, sellers, apply, help, contact, blog, privacy, search, cart, favourites.
- Each in pine, terracotta, sunset × organic, pill × light, dark at 1440 and 390 px, scanned with `pg_contrast.js` for text under its minimum, sideways scroll, PHP messages and script errors.
- `shop` and `my_account` cannot be drawn by the preview (404).

## Which tests cover it?
- `test_market_assembly_follows_the_theme` in `tests/design_template_market_assembly_test.php`.

Related: docs/memory/designer/design-template-market.md, docs/memory/designer/design-template-theme-colours.md
