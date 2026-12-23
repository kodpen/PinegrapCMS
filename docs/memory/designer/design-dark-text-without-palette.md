---
name: design-dark-text-without-palette
description: Coloured words (text-danger, text-success, text-primary) and outline buttons of the site's widgets on a dark page without a colour palette: their ink, and why an owner's own colour must win over it
module: design_themes
---

## Why do coloured words need an ink of their own on a dark page?
- Bootstrap 5.3.8 keeps the light page's colours of `.text-danger`, `.text-success`, `.text-primary` and the outline buttons under `data-bs-theme=dark`: 3.29:1 to 3.43:1 on #212529, where text needs 4.5:1 (#18835).
- `themes/bridge.css` corrects them, but it loads only with a look, a palette or the design's variables (`design-theme-look-and-palette.md`). The system widgets of a design with none of the three carry the same classes, and so do the pages a site has already saved.

## Which colours of an owner must win over that ink?
- `--bs-<role>-rgb` set by hand on `:root` (the Themes panel, User Styles, a theme file): the classes read it, so a value set on the element itself hides it. `@container style(--bs-danger-rgb: 220,53,69)` asks whether the page still has Bootstrap's own value.
- `--bs-btn-color` set on `.btn-outline-…` in User Styles: a rule of the same weight wins only by standing later. `pg_carousel_layout.css` is linked by the widget, inside the page's body and after the head's styles, so a button rule there beats the owner's; a stylesheet right after Bootstrap's does not.

Related: docs/memory/designer/design-theme-dark-lines.md, docs/memory/designer/dark-device-visitor-hunt.md, docs/memory/designer/design-theme-look-and-palette.md
