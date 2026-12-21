---
name: design-template-photo-theme
description: Photography Studio template 2.1.1: fonts and corners from the look, the dark filmstrip, the step marks, the settings rule, card edges, dark theme lines; what keeps a fixed colour; what was opened
---

## What did 2.1.1 change?
- Its fonts and heading tokens stand only under `[data-pg-look="minimal"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants, `--pg-brand-weight` with them. `pph-display` and `pph-brand` take `--pg-display-weight` / `--pg-brand-weight`, so another look's weight reaches the titles ([[design-template-look-wins]]).
- No `btn` or `badge` node keeps a fixed corner. It left the look-wins test's pending list.
- Cards lost `border-0`, the feature tiles became `card`s: the look draws the edge. With `border-0` Paper's cards had none and Bold's hard shadow stood without its outline.
- Sample portraits are the neutral `f1f5f9/334155`, the breadcrumb's Homepage link `link-body-emphasis`.
- The heading serif has one weight: `font-synthesis-weight:none` under the own look, or `fw-semibold` titles were drawn as a thickened copy.
- The step numbers of the contact sheet were ovals (padding round a digit): `pph-step`, 2rem square. The Client Area's icon tiles were stretched over their cards: `align-self-start`.
- Behind the shot: the settings' rule ran through the "Camera settings" heading (a `g-3` row's negative margin): `mt-0` on the list.

## What holds the dark theme?
- The filmstrip is drawn in `--bs-emphasis-color`, white in the dark theme: `pph-film` on the strip gives it black and light words there.
- An ink primary or second colour is as dark as the page: `.btn-primary`, `.btn-secondary` and the filled badges carry the palette's line colour (`--pg-primary-line`, `--pg-secondary-line`) as their edge.
- A look without card outlines (Pill, Layered) draws a card by its shadow, which a dark page swallows: on the page background a card is 5% lighter (`--bs-card-bg`), on a grey band it keeps the page's colour.
- A text box takes `--pg-radius-lg` at most: Pill rounds a field fully, which draws a tall one as an oval.

## What keeps a fixed colour, and why?
- The rating stars (`text-warning`, with the rating in words), the comment status (`text-danger-emphasis`), the e-mails' inline colours: a mail client reads no theme.

## What was opened?
- Sandbox, the templates' own preview markup of every page (the private ones and those with an unfilled starter widget too; the widget itself is not drawn there), with `data-pg-look`, `data-bs-theme`, the look's and the palette's stylesheet set in the browser: warm-mono, nordic, steel × minimal, layered, pill (far), light and dark, 1440 and 390 px, scanned with `pg_contrast.js` and for sideways scroll, clipped headings and wrapped buttons: none left. The pages were then looked at by eye.

## Which tests cover it?
- `tests/design_template_theme_pass_photo_forum_test.php`, shared with wedding, construction and forum.

Related: docs/memory/designer/design-template-photo.md, docs/memory/designer/design-template-photo-pages.md, docs/memory/designer/design-template-theme-colours.md
