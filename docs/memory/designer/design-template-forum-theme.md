---
name: design-template-forum-theme
description: Community Forum template 1.4.1: Figtree only under its own look (minimal) and with no look, corners from the look, dark theme button edges, neutral portraits; what was opened
---

## What did 1.4.1 change?
- Figtree and the heading tokens stand only under `[data-pg-look="minimal"]` and `[data-pg-look=""]` with their `[data-bs-theme]` descendants; any other look gives its own type ([[design-template-look-wins]]). JetBrains Mono (`--pf-mono`) stays for code under every look: it is what code looks like, not the site's type.
- `.pf-display` takes `--pg-display-weight`; its tight tracking (`--pf-display-tracking`) is the own look's, another look's heading tracking replaces it.
- The theme switch and two status badges lost `rounded-pill`. The forum's own `pf-badge` and `pf-tag` took `--pg-radius-badge` before.
- Dark theme: a filled button carries the palette's line colour as its edge (Pine's second colour is as dark as the page).
- Sample portraits are the neutral `f1f5f9/334155` (were Aurora's indigo). It left the look-wins test's pending list.
- A text box takes `--pg-radius-lg` at most: Pill rounds a field fully, which draws a tall one as an oval.

## What keeps a fixed colour, and why?
- The rating stars, the comment status and the e-mail frames, light by design ([[design-template-forum-layout]]).

## What was opened?
- Sandbox, the templates' own preview markup of every page (the private ones and those with an unfilled starter widget too; the widget itself is not drawn there), with `data-pg-look`, `data-bs-theme`, the look's and the palette's stylesheet set in the browser: pine, nordic, aurora × minimal, pill, paper (far), light and dark, 1440 and 390 px, scanned with `pg_contrast.js` and for sideways scroll, clipped headings and wrapped buttons: none left. The pages were then looked at by eye.

## Which tests cover it?
- `tests/design_template_theme_pass_photo_forum_test.php`, shared with photo, wedding and construction.

Related: docs/memory/designer/design-template-forum.md, docs/memory/designer/design-template-forum-layout.md, docs/memory/designer/design-template-theme-colours.md
