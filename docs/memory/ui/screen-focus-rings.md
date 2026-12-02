---
name: screen-focus-rings
description: Focus rings drawn by a screen's own styles use the 2px --pg-primary-ink outline, inset inside clipping boxes; which screens were moved and which still wait
---

## Which colour does a screen's own ring use?
- `--pg-primary-ink` (2px outline), like the global ring (`panel-focus-ring.md`), never `--pg-primary` (`#64b5f6`, about 2.2:1 on white) or the 35% `--pg-focus-ring-color` alone.
- Inside a box that clips (a scroll box, a card) the outline is inset: `outline-offset: -2px`.

## Which screens were moved, and why?
- #3435: the API application rows (`api_settings.php`; the row had `outline: 0` in the unlayered page style and showed only the hover tint, `.api-scroll` clipped the global halo), the dashboard card lists (`welcome.php`, `dashboard-scroll-regions.md`), the guided tour's text and buttons (`pg_tour.css`; on Next the light ring matched the button fill) and the File Manager tree and list-heading rings (`view_folders.php`).
- `tests/faint_focus_rings_test.php` pins them.
- #3477: the sortable heading buttons (`.pg-sort-btn`, style `#pg_sort_style`) and the list quick-edit cells (`td[data-pg-edit]`, inset, style `#pg_list_edit_style`) in `assets/js/backend.src.js`. Both styles are injected unlayered, so they beat the global ring in `@layer custom`; only their colour changed. `tests/backend_js_focus_rings_test.php` pins them.
- 2026-12-02: the rich text editor (CKEditor 4): its writing area is an iframe the global ring never reaches, so Tab into it showed no focus. `.cke_chrome.cke_focus` in `backend.src.css` draws the ink outline round the frame; `tests/faint_focus_rings_test.php` pins it.
