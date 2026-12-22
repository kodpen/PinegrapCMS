---
name: design-template-sportsclub-theme
description: Sports Club template 2.1.1: fonts only under its own look (bold), capitals kept in every look, no pill buttons or badges, shirt numbers readable on a dark page, card edges, neutral portraits
---

## What did 2.1.1 change?
- Its fonts and heading tokens (Barlow Condensed, Inter, weights, tracking) are declared only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). `psp-display` keeps its own weight and spacing only there; its capitals stay in every look, as they are the template's character. Inter is loaded up to 800: Layered and Pill set 700 and 800, which fell back to 600.
- No `btn` or `badge` node keeps `rounded-pill`; it left the look-wins test's pending list.
- The squad's shirt numbers (the block's `pg-sc-number`) took `--bs-primary` as it is, 1.97:1 on a dark page in Pine: there `psp-number` on them gives `--pg-primary-fg`, the primary made readable.
- Filled cards lost `border-0`, the match day band's last result card too: the look draws the edge (Bold's outline beside its hard shadow). On a dark page cards, lists and accordions also get a hairline (`outline`), as Layered gives only a shadow, which a dark page swallows; solid buttons get an edge mixed from their text colour.
- An event's facts keep their label on one line. On a phone the account bar's icon is hidden, as it stood on a line of its own.
- Sample portraits and sponsor marks are the neutral `f1f5f9/334155` (were green in every palette).

## What keeps a fixed colour, and why?
- Won and Lost, the league table's promotion and relegation marks, the alerts, the rating stars and the comment status say a status. The e-mail pages keep their inline green: a mail client reads no theme.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in pine, berry, forest × bold, layered, pill × light, dark at 1440 px, and in pine at 390 px, scanned with `pg_contrast.js` (1,584 views). By eye: every page at 1440 px under Pill (light) and Layered (dark), the home in the three looks, four pages at 390 px.
- Not drawn this way: the pages whose widget the editor builds (the booking slots, calendar, product, cart, checkout, order, sign-in, password, profile, address book).

## Which tests cover it?
- `tests/design_template_look_follow_test.php`, `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-sportsclub.md, docs/memory/designer/design-template-sportsclub-pages.md, docs/memory/designer/design-template-theme-colours.md
