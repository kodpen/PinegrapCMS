---
name: design-template-restaurant-theme
description: Restaurant template 2.0.2: fonts only under its own look (elegant), no pill buttons or badges, diet tags on the palette, round hero plate, aligned wine prices, footer hours, card edges
---

## What did 2.0.2 change?
- Its fonts and heading tokens (Cormorant Garamond, Jost, weights, tracking) are declared only under `[data-pg-look="elegant"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). `prt-display` keeps its light 500 only there; under another look a title takes that look's weight and tracking (Paper showed 500 and 600 titles side by side).
- No `btn` or `badge` node keeps `rounded-pill`; it left the look-wins test's pending list.
- The diet tags were green, blue and red in every palette: Vegetarian, Vegan and Gluten free are now the second colour's tint, Spicy the primary's. Contains nuts keeps the warning colour, as it names an allergen.
- The evening hero's plate was drawn as a tall oval in every look: the picture's `height` attribute won over the block's `aspect-ratio`. `.pg-restaurant-plate img{height:auto}` makes it round. Its caption and `alt` no longer name a dish on a sample picture ([[design-template-sample-pictures]]).
- The footer's opening hours fell out of their line in larger type: a `div` inside a `p`, which a browser closes first. They are a `span` now.
- The wine list's tables share one width for the glass and bottle columns (`prt-wines`), so the prices line up down the page.
- Filled cards lost `border-0`: the look draws the edge. On a dark page cards, lists and accordions also get a hairline (`outline`), and solid buttons an edge mixed from their text colour.
- Sample portraits are the neutral `f1f5f9/334155` (were a burgundy tint in every palette). On a phone the account bar's icon is hidden, as it stood on a line of its own.

## What keeps a fixed colour, and why?
- A dish's badge (`text-bg-warning`: Sold out today among them), the nuts tag, the alerts, the rating stars and the comment status say a status. The e-mail pages keep their inline burgundy: a mail client reads no theme.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in terracotta, olive, burgundy × elegant, paper, pill × light, dark at 1440 px, and in terracotta at 390 px, scanned with `pg_contrast.js` (1,200 views). By eye: every page at 1440 px under Paper (light and dark), the home in the three looks, five pages at 390 px.
- Not drawn this way: the pages whose widget the editor builds (the chef's table's slots, product, cart, checkout, order, sign-in, password, profile, address book).

## Which tests cover it?
- `tests/design_template_look_follow_test.php`, `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-restaurant.md, docs/memory/designer/design-template-restaurant-pages.md, docs/memory/designer/design-template-theme-colours.md
