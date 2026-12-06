---
name: design-template-cafe-theme
description: Cafe template 1.3.1 (cafe-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the tests
---

## What was fixed?
- The home hero's Book a Table was `btn-outline-primary` on the hero's `bg-primary-subtle`: 4.3:1 in clay-sky and terracotta, light. Now `btn-secondary`, as the recipe for a second action on a tint ([[designer-block-theme-surfaces]]).
- The page header's second button (Corporate's See the packages, Careers' Apply now): the same fault and fix.
- The page header's breadcrumb Homepage link was `link-secondary`: 4.03:1 in cocoa, light, on every page with a header. Now `link-body-emphasis`.
- The dish badge ("New") was `text-bg-warning`, the stamp card's free tenth stamp `bg-warning-subtle … border-warning`: the same yellow in every palette. Now `text-bg-secondary` and `bg-primary-subtle text-primary-emphasis border-primary`.
- Three small buttons (the AI summary's two, the comment form's Send) lost `rounded-pill`: the look gives the corner. Badges keep their pill.
- Sample portraits went from brown `f1e6dc/6f4e37` (and `6f4e37/ffffff`) to the neutral `f1f5f9/334155`.

## What keeps a fixed colour, and why?
- The diet key's tones (vegetarian and vegan green, gluten free blue, nuts yellow, spicy red, `bg-<tone>-subtle text-<tone>-emphasis`): they carry a meaning beside their icons. The rating stars keep `text-warning`, with the rating in words. The e-mail pages keep their inline colours: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-cafe&page=<key>&look=<look>&palette=<palette>`, with `data-bs-theme` set for dark: home, menu, locations, corporate, events, about, contact, reservation, careers, blog, newsletter, privacy, each in clay-sky, terracotta, cocoa × organic, pill × light, dark, at 1440 and 390 px, scanned with `pg_contrast.js`; after the fixes nothing under its minimum, no sideways scroll, no PHP warning.
- `book_online` cannot be drawn by the preview (its booking widget needs a request): the placeholder page answers 404.

## Which tests cover it?
- `test_design_template_cafe_follows_the_theme` and `test_design_template_cafe_page_header_on_the_tint` in `tests/design_template_cafe_test.php`.

Related: docs/memory/designer/design-template-cafe.md, docs/memory/designer/design-template-theme-colours.md
