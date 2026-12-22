---
name: design-template-theatre-theme
description: Theatre template 2.0.1: fonts only under its own look (luxe), no pill buttons or badges, rounded panels, card edges and seat plan readable on a dark page, neutral portraits
---

## What did 2.0.1 change?
- Its fonts and heading tokens (Playfair Display, Karla, weights, tracking) are declared only under `[data-pg-look="luxe"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). `pth-display` keeps its own weight and spacing only there; under another look a title takes `--pg-heading-weight` and `--pg-heading-tracking`, or two weights of titles stood on one page.
- No `btn` or `badge` node keeps `rounded-pill`; it left the look-wins test's pending list.
- Panels and pictures that were square in every look (how to get there, ways to help, the request pages' side boxes and notes, the production and performance forms, a production's second and third photo, the framed pictures of Your Visit and About) are `rounded-3` or `rounded-4`: beside Pill's and Layered's round cards they looked like another site's.
- Filled cards lost `border-0`: the look draws the edge. On a dark page cards, lists and accordions also get a hairline (`outline`, following the corners), as Layered and Pill give only a shadow, which a dark page swallows; solid buttons get an edge mixed from their text colour.
- The seat plan's stalls took `--bs-primary` as it is, nearly lost in Plum on a dark page: there `pth-stalls` on that band gives `--pg-primary-fg`. The circle and balcony bands keep the block's colours, so the three stay apart.
- Sample portraits are the neutral `f1f5f9/334155` (were a crimson tint in every palette). On a phone the account bar's icon is hidden: with a wider body face it stood on a line of its own.

## What keeps a fixed colour, and why?
- On Sale and Few Left (`text-bg-success`, `text-bg-warning`), the alerts, the rating stars and the comment status say a status; the stage's lamps are the block's drawing. The e-mail pages keep their inline crimson: a mail client reads no theme.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in berry, plum, crimson × luxe, layered, pill × light, dark at 1440 px, and in berry at 390 px, scanned with `pg_contrast.js` (1,320 views). By eye: every page at 1440 px under Pill (light) and Layered (dark), the home in the three looks, five pages at 390 px.
- Not drawn this way: the pages whose widget the editor builds (calendar, product, cart, checkout, order, sign-in, password, profile, address book).

## Which tests cover it?
- `tests/design_template_look_follow_test.php`, `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-theatre.md, docs/memory/designer/design-template-theatre-pages.md, docs/memory/designer/design-template-theme-colours.md
