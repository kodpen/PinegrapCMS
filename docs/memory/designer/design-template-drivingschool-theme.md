---
name: design-template-drivingschool-theme
description: Driving School template 1.1.5: fonts only under its own look (bold), no pill buttons or badges, licence plates in a sans under every look, aligned test day, card edges, neutral portraits
---

## What did 1.1.5 change?
- Its fonts and heading tokens (Barlow, Inter, weights, tracking) are declared only under `[data-pg-look="bold"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants: any other look gives its own type ([[design-template-look-wins]]). `pdr-display` keeps its own weight and spacing only there; under another look a title takes that look's. Inter is loaded up to 800: Pill sets 700 and 800, which fell back to 600.
- Licence plates (`pdr-plate`, and `pdr-sign` on the board's plates) and the format and try badges (`pdr-badge`) are signs: under a look with serif headings (Paper) they take the body face, not the serif.
- No `btn` or `badge` node keeps `rounded-pill`; it left the look-wins test's pending list.
- The test day's times share one width (`pdr-time`), so the stages' titles line up beside "1 hour before" and "5 min" alike.
- Filled cards lost `border-0`: the look draws the edge (Bold's outline beside its hard shadow). On a dark page cards, lists and accordions also get a hairline (`outline`), and solid buttons an edge mixed from their text colour: the second colour of Royal and Amber is as dark as the opening band.
- Sample portraits are the neutral `f1f5f9/334155` (were an amber brown in every palette). On a phone the account bar's icon is hidden, as it stood on a line of its own.

## What keeps a fixed colour, and why?
- The theory section's road signs (yellow warning, red ban) and the test sheet's fault levels and Passed badge: road signs and results have those colours. The alerts, the rating stars and the comment status say a status. The e-mail pages keep their inline amber: a mail client reads no theme.

## What was opened for it?
- Sandbox, every page drawn from the template's own trees in royal, berry, amber × bold, pill, paper × light, dark at 1440 px, and in royal at 390 px, scanned with `pg_contrast.js` (1,176 views). By eye: every page at 1440 px under Paper (light) and Pill (dark), the home in the three looks, four pages at 390 px.
- Not drawn this way: the pages whose widget the editor builds (the booking slots, sign-in, password, profile, address book).

## Which tests cover it?
- `tests/design_template_look_follow_test.php`, `tests/design_template_look_wins_test.php`.

Related: docs/memory/designer/design-template-drivingschool.md, docs/memory/designer/design-template-drivingschool-pages.md, docs/memory/designer/design-template-theme-colours.md
