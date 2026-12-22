---
name: panel-favicon
description: Panel favicon (tab icon): the menu row's drawing in bold white on a full-colour category tile, one colour set for light and dark tab strips, the red unread dot top right
module: panel_favicon
---

## What does a panel tab show?
- The drawing of the main menu row the screen opens (`pg_menu_icon()`) in white, on a rounded tile filled with the row's category colour: Pages teal, Orders amber, ERP lime, Workspace blue. A screen with no row (Site Settings, My Account) shows the Dashboard row's tile.
- `output_menu()` records the row its file switch marks (`pg_panel_favicon_row(pg_panel_favicon_slot_row($active_menu, $menu_items))`); `output_header()` prints the links after the menu is drawn. There is no second script-to-row list.
- Owner (2026-12-19): the tile carries no brand dot; the only dot is the red notification dot.

## How is the tile drawn?
- `pg_panel_favicon_svg($name, $tone, $dot)` (`includes/fn/panel_favicon.php`): 24×24, `rect width=24 height=24 rx=6` filled with the tone, no edge line. Drawing white in `translate(2 2) scale(.833)` (about 83 % of the tile), stroke 2.8 (about 40 % thicker than the old 2.3 at .733).
- The drawing is `pg_menu_icon()`'s body without moves and live parts; `pg-mi-f`/`pg-mi-h`/`pg-mi-date` become white fill, tile-colour fill, white text (Calendars' day).
- Tones: `pg_panel_favicon_tones()` (tone => one hex) is the only copy. Every tone keeps white at WCAG 3:1 or more; a tone that fails is darkened, and `tests/panel_favicon_test.php` checks each.

## Is there a dark set?
- No. One colour set for light and dark tab strips: no `prefers-color-scheme` rule, no pale dark tones; `pgFaviconRefresh()` ignores the panel's theme.
- Architect (2026-12-19): look C — full-colour tile, white drawing at ~83% and ~40% thicker, one colour set for light and dark with white ≥ 3:1, dot top right with a white ring; chosen because at 16 px the eye reads the colour mass first and the pale grounds of A/B merged with the tab strip.
- Symptom: in a dark Chrome strip the owner could not make out the tabs (dark navy tile, thin blue drawing).

## When is the red dot shown?
- Only while the screen's own menu row has a count or the bell has unread notifications. Counts on other rows never light it; a screen with no row of its own (the Dashboard tile) looks only at the bell.
- Architect (2026-12-19, agent channel message 4356): own row or bell only, because the other rows' counts (orders to ship, overdue ERP records, unread forms) are standing counts: the dot never went out and said nothing.
- Own row: the `a#menu_item_N.active` of `.pg-menu-main` holds a `pg-menu-badge`; `pg_panel_favicon_own_row_count()` reads the drawn menu for the server's starting state, `pgFaviconOwnRowCount()` (`backend.src.js`) the live one. The bell: `check_unread_notifications()`; a MutationObserver on `#menu` follows live counts.
- The dot sits top right (`cx=19.5 cy=4.5 r=3.6`, `#e5484d`) with a white ring (stroke 1.6) so it reads on red and pink tiles; the dot variant differs from the plain tile only by the `<circle class="d">`.

## What do browsers without SVG favicons get?
- After the SVG link: `assets/images/icon-192.png` as a 192 px icon and as `apple-touch-icon`. Private label: `LOGO_URL`. The Pinegrap Premium screen (`license_check()`, `'favicon' => 'app'`) shows the app icon only.

## Which screens wear the site's icon?
- Visitor screens of `output_header_secure()`: `panel-favicon-visitor-screens.md`.

## What happened to the old icons?
- `assets/icons/` was removed and is on `pg_clean_up_file_list()`. The `icon` header property is still accepted by `output_header()`/`output_header_secure()` (about 400 calls) but no longer read.

## How is it tested?
- `tests/panel_favicon_test.php`: every switch row has a drawing, each tone keeps white at 3:1, each tile is well-formed XML with no colour-scheme rule and no edge, the dot is top right with a white ring and the only difference, only the own row's count lights it, the visitor screens (their title: `visitor-screen-title.md`), the Premium screen, the Cleanup list.
