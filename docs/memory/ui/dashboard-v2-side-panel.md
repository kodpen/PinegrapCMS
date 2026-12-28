---
name: dashboard-v2-side-panel
description: New dashboard side panel (#4888): gallery.php data, pg_dash_panel.js (work area, gallery, Add card tile, top section, look) and its hooks with the edit script
---

## Where does the gallery's data come from?
- `includes/dashboard/v2/gallery.php`: `pg_dashboard_v2_gallery_cards()` gives every card of `cards.php` its line, `new` (1 when no old widget grew into it) and a sketch kind (`pg_dashboard_v2_sketches()`, drawn as in `dashboard-v2-sketches.md`). Kept apart from `cards.php` so card steps flipping `$built` do not touch it. `pg_dashboard_v2_config()` copies them onto `config.cards` and sends each preset's `recommended` cut to the visible cards.
- Only built cards the person may see are in `config.cards`, so the gallery offers only those.

## How does the panel work?
- `pg_dash_panel.js` (bundle `pg_dash.min.js`, after `pg_dash_edit.js`). On entering edit mode the greeting/status row and the grid move into `.pg-dash-work-main` beside `aside.pg-dash-side` (wraps below under about 1000 px); leaving puts them back.
- The edit script calls `pgDash.panel.opened/closed/cancel/saved/changed`; the panel uses `pgDash.edit.state()`, `greetingChanged()`, `statusChanged()`, `cardsChanged()` and `remove(id)`.
- While it stands beside the cards (`@container pgdash (min-width: 60.5rem)`: 36rem of cards, the gap and its 23rem) `aside.pg-dash-side` is sticky 12 px under the edit bar, as tall as the window allows, with its own scroll (DG1).
- Gallery: search folds case, Turkish i forms and marks (`pgFoldTR`); pills All, Recommended (only while the preset recommends a visible card), the categories holding a visible card (`dashboard-gallery-hunt.md`); Add puts the card last at its default width and period; RECOMMENDED shows only while the card is off the dashboard. Order: [[dashboard-v2-gallery-order]].
- The Add card tile (`.pg-dash-addtile`, not drawn while locked) is the grid's last cell; `pgDash.place()` moves it back to the end.

## What do Top section and Look do?
- Top section switches set `state.top`; a greeting part switched off stays drawn but `hidden` (a part the server did not draw shows after Save's reload).
- Look: Card style is a grid of faces, one radio group (`dashboard-v2-looks.md`); backdrop, density and lights are segments. Picks show at once (`data-widget-theme`, `data-panel-backdrop` with Auto resolved from `choices.auto`, `pg-dash-compact`, `pg-dash-calm`). The look is sent with the layout only once the person picked one, so the site's Appearance values keep reaching them until then; Cancel restores it.

## How do edit mode and the panel look (V3, #8222)?
- From the drawings (pictures 05-11) on the `--pgd-*` palette: `--pgd-pick` / `-pick-line` (pressed option, cyan), `--pgd-edit-bg` / `-edit-line` / `-edit-dash` (bar, tool row, dashed card frame), `--pgd-check`, `--pgd-tag-new` (fuchsia NEW), `--pgd-live`.
- One segment look for presets, widths, period, compare and look options (`.pg-dash .pg-dash-segment > .btn`: 34 px, hairline splits, 10 px frame); in the panel it keeps its own width (`align-self: flex-start`). Bar buttons are `.pg-dash-btn`, Save `.pg-dash-btn-main`; the bar carries a pencil chip.
- The panel is a `pg-dash-card` (it wears the card face); checks are `.pg-dash-check` (native box, `accent-color`), fields `.pg-dash-field` (40 px), small buttons `.pg-dash-btn-sm`.
- A hidden System Status in edit mode is one dashed line, "System Status hidden" and Show (`.pg-dash-status-off`); Details is hidden while editing.
- Kept different: the bar is a rounded band inside the page, not a full-width strip (the panel frame has no edge to edge row); preset label and button words are the language file's ("Ön ayar", "İptal Et", "Bitti").

## What was checked?
- `tests/dashboard_v2_gallery_test.php`. The bundle ran headless in Chromium on a static page with a stubbed `$.ajax` at 1280 and 390 px, light and dark: gallery, search, Recommended, add/remove with focus kept, top switches, look, cancel. Not on a running panel.
