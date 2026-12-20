---
name: designer-home-pictures
description: The Page Design Studio home's and Choose a Template's pictures: a design's real page, templates' home pages, the theme picker that redraws them, the drawings as the fallback
module: design_previews
---

## What does a design's card show?
- A design's large card and tile: the page the card's Edit opens (home first, else the first page the operator may open) as a first-time visitor sees it, `design_preview.php?page_id=` in a live picture (`pg_designer_list_thumb($d, $open)`, `design-preview-address.md`). Until it arrives, or when it cannot be drawn: the template's drawing in the design's theme, else the blank outline. No page to open: the blank outline alone. The browser bar's address stays.
- The address carries `&v=<page_timestamp>-<style_timestamp>` (`pg_designer_design_picture_src($open, $d)`): `design_preview.php` lets the browser keep a design page five minutes, so before #17092 a page saved or put on the site kept its old picture on the home for up to five minutes.

## What does Choose a Template show?
- Choose a Template: each card the template's home page (`&still=1`: no script), the version badge on it; a template with no page a preview can show keeps its drawing. "Preview" (an `<a target="_blank">`) opens the tour in the card's theme; "Use this theme" is gone (owner 2026-11-05, `workflow/decisions-made-product-35.md`).
- The "Theme" row and the theme picker above the cards (`pg_designer_template_theme_picker()`, `theme-picker-new-design.md`): its first card "Each template in its own theme" (`@template` for both) is worn at the start: each card shows and opens in the theme its file names (no look named: the default look, `pg_design_default_look()`, as the installer since #7409; no palette named: none).
- Another pick sets each card's wanted address; 300 ms after the last change `PGLivePicture.set()` redraws through the frame queue, two at a time, cards in view first (`design-live-pictures.md`). Use This Template always carries `&look=&palette=` (empty = plain).
- Twins: `pg_designer_template_card_theme()` / `theme()`, `pg_designer_template_theme_query()` / `themed()`; the PHP address equals the script's, so the first sync reloads nothing.

## Where is it?
- `includes/designer_screen.php`: `pg_designer_list_thumb()`, `pg_designer_design_picture_src()`, `pg_designer_list_drawing()`, `pg_designer_template_card_theme()`, `pg_designer_template_picture_src()`, `pg_designer_template_theme_query()`, `pg_designer_template_modal()`, `pg_designer_template_theme_picker()`; frameless boxes in `assets/css/designer_home.css`. Tests: `tests/designer_home_test.php`.
