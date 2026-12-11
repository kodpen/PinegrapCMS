---
name: install-design-step
description: The installer's Design step: purpose chips and search over live-picture tiles, the chosen template's block, theme cards and tour, "choose later", the classic sample site link, 1440 px
module: install_first_day
---

## What does the design step show? (#7409)
- One lead line with the shared points; above the grid the chosen template's block: its home page large in `.pg-design-frame` (desktop scaled, or the phone switch), name, page count, description, highlights in a `<details>`, the theme: four ready-theme cards and "All themes" (`designer/theme-picker-install.md`).
- A click on the picture or on "See all pages in a new tab" opens the tour (`install_action=design_tour`, `pg_design_tour_html()`) with `window.open`, so its continue button can close the tab.
- Drawn by `pg_install_ui_design_step()` in `includes/install/design.php` (ND5), styles in the installer block of `backend.src.css`, filtering in `assets/js/pg_install.js` (`PGInstall.filterDesigns()`). Test: `tests/installer_design_step_test.php`.
- The grid: one tile per template, a live picture of its home page (`pg_design_live_picture()`, `pg_live_picture.min.js`) in the template's own look and palette, the drawing as fallback; Recommended on the first. The radios and `data-design`/`data-kinds` stay; the tiles' `local` follows the language chosen on the Language step (`pg_install_preview_language()`, `PGLivePicture.set()`).
- Picking a template (by hand or the one offered first) sets the hidden fields `design_template_look` and `design_template_palette` to its own look and palette (`pg_design_template_theme()`; none named: the default look, `pg_design_default_look()`, on the tile too); a theme card or "All themes" changes both. Before the form is sent the server prints the selected template's theme in the fields.
- Width: the frame's column is 1440 px on the Design step (`.pg-wide-step`); tiles 2 a row, 3 from 768, 4 from 1280, 5 from 1536.

## How do the purpose chips and the search work? (ND5)
- On top "What is this site for?": one `.pg-seg-item` chip per `pg_launch_journey_purposes()`, with the count of templates made for it (`data-purpose` on a tile from `pg_launch_journey_template_purpose()`). Pressed again, a chip is taken back. The hidden `site_purpose` field posts it.
- A chip shows only its templates; a purpose no template is made for (Agency, Other) shows them all and says so. The search box (not posted) narrows by name, description and highlights. A chosen template the filter hides gives way to the first one left.
- The answer is written by the owed last step `site_purpose` into the `launch_journey` row's `purpose` (`pg_install_site_purpose_write()`), so the first day's purpose dialog does not open. A restored backup gets nothing.

## What are "later" and the classic sample site? (ND5)
- "I will choose the design later in the panel" (`design_template=later`): no pages (`install-baseline-path.md`); the owed step `design_later` writes the config_text row `install_design_later` and switches maintenance mode on: a "being set up" page until the first design (`install-design-later.md`).
- "Install with the classic sample site (advanced)" is a small button under the tiles (`design_template=standard`), in place of the "Standard installation" row (owner 2026-12-01: it stays a choice, in second place). English for every language; else a quiet line says so.

## Why are the designer's script files loaded one by one?
- In development mode (or with the .min.js missing) `pg_js_bundle_urls('assets/js/style_designer.min.js')` gives several sources. They were glued into one address, the script never loaded and a template install stopped with "The design template could not be prepared in this browser". The step now gets the list as JSON and loads each after the one before (#7409).

Owner decisions (home page only, tour, 1440 px): `workflow/decisions-made-product-35.md`.

Related: docs/memory/platform/install-overview.md, docs/memory/platform/design-template-install-at-setup.md, docs/memory/designer/design-live-pictures.md
