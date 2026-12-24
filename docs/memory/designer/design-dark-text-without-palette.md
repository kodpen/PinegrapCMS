---
name: design-dark-text-without-palette
description: Coloured words and outline buttons of the site on a dark page without a palette: the inks of dark_text.css and bridge.css, when each is linked, why an owner's colour wins
module: design_themes
---

## Why do coloured words need an ink of their own on a dark page?
- Bootstrap 5.3.8 keeps the light page's colours of `.text-danger`, `.text-success`, `.text-primary` and the outline buttons under `data-bs-theme=dark`: 3.29:1 to 3.43:1 on #212529, where text needs 4.5:1 (#18835).
- Since #18928 they take Bootstrap's own dark text shades there: danger #ea868f, success #75b798, primary #6ea8fe, secondary #adb5bd, 6.1:1 to 7.4:1. Text and outlines only: a filled part and the hover fill of an outline button keep their colour.

## Which stylesheet gives the ink?
- With a look, a palette or the design's variables: `themes/bridge.css`. The inks are the last choice before Bootstrap's colour, so the shade a palette or the Variables window writes (`--pg-<role>-fg`, `-line`) comes first. No palette writes a success shade, so `.text-success` takes the ink with every palette.
- With none of the three: `themes/dark_text.css`, linked right after Bootstrap by `pg_design_dark_text_place()`, beside the Bootstrap row of the assets panel too. The two files are never linked together.

## Which page links dark_text.css?
- One that can be dark: the design has a colour mode (light too, a visitor may choose dark), the page carries a theme switcher, or its markup has `data-bs-theme="dark"` on a part. Any other page gets no request.
- The designer's canvas (`_sdThemeApply()`) and Preview (`_sdPreviewDocHtml()`) link it on every Bootstrap design without the bridge: both can be turned dark there.
- Not linked in the template preview (`pg_design_template_preview_html()`, `design_preview.php`).

## How does a light part of a dark page keep its colours?
- The inks are variables on `:where([data-bs-theme=dark])`. A light section and the fills that stay light (`.bg-white`, `.bg-light`, `.bg-warning`, `.bg-info`, `.text-bg-…`) set them to `initial`, so `var()` falls back to Bootstrap's colour.
- All of it is inside `@media screen`: on paper no ink is set and the light colours stay.

## Which colours of an owner win over the ink?
- `--bs-<role>-rgb` set by hand on `:root` (User Styles, a theme file): `@container not style(--bs-danger-rgb: …)` asks whether the page still has Bootstrap's own value and drops the ink when it has not. A browser without style queries shows the ink. In `bridge.css` danger has no such question (#9097).
- A rule for the class itself (`.text-danger`, `.btn-outline-secondary`): no selector weighs more than one class and the file stands before the site's styles, so the later rule wins. `pg_carousel_layout.css` could not do this: a widget links it in the page's body, after them.

## What guards it?
- `tests/site_dark_page_text_test.php` (contrast, selector weight, which page links it and where, canvas and Preview) and `tests/design_themes_catalog_test.php` (the inks of `bridge.css`).

Related: docs/memory/designer/design-theme-dark-lines.md, docs/memory/designer/dark-device-visitor-hunt.md, docs/memory/designer/design-theme-look-and-palette.md
