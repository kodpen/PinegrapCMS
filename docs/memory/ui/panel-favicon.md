---
name: panel-favicon
description: Panel favicon (tab icon): the open menu row's drawing on its category tile, light and dark in one SVG, the red unread dot, the site icon on visitor screens
module: panel_favicon
---

## What does a panel tab show?
- The drawing of the main menu row the screen opens (`pg_menu_icon()`), on a rounded tile in the row's category colour: Pages teal, Orders amber, ERP lime, Workspace blue. A screen with no row (Site Settings, My Account) shows the Dashboard row's tile.
- `output_menu()` records the row its file switch marks (`pg_panel_favicon_row(pg_panel_favicon_slot_row($active_menu, $menu_items))`); `output_header()` prints the links after the menu is drawn. There is no second script-to-row list.
- Owner (2026-12-19): the tile carries no brand dot; the only dot is the red notification dot.

## How is the tile drawn?
- `pg_panel_favicon_svg($name, $tone, $dot)` (`includes/fn/panel_favicon.php`): 24×24, `rect x=.5 y=.5 23×23 rx=6.5`. Light: ground tone 14 % over `#ffffff`, edge 32 %. Dark: 18 % and 40 % over `#11132b`, drawing in the dark tone. Drawing in `translate(3.2 3.2) scale(.733)`, stroke 2.3.
- The drawing is `pg_menu_icon()`'s body with the moves (`data-m`, `pathLength`, animation delays) and live parts (the flows dot, Calendars' clock marks) dropped; `pg-mi-f`/`pg-mi-h`/`pg-mi-date` become ink fill, ground fill, ink text.
- Tones: `pg_panel_favicon_tones()` is the only copy. The dark grey (`#b4bac2`) is lighter than the menu's so it reads on a dark tab strip.

## How are light and dark chosen?
- One SVG holds both sets; `@media (prefers-color-scheme:dark)` inside it switches, so the browser picks.
- The panel's own theme (localStorage `pinegrap backend color scheme`, `data-bs-theme`) wins: when it differs from the browser's, `pgFaviconRefresh()` (`backend.src.js`) rewrites that rule to `@media all` or `@media not all`. `setTheme()` and a scheme change call it.

## When is the red dot shown?
- While anything unread counts: the bell (`check_unread_notifications()`), any `.pg-menu-badge` in `#menu` (forms unread, orders to ship, ERP overdue, incoming e-mail, chat, the Workspace list's rows). A MutationObserver on `#menu` follows the badges, so `workspace_side.js` and `workspace.js` need no hook.
- The server prints the starting state: the dot when the drawn menu holds a `pg-menu-badge`. The dot variant differs from the plain tile only by the `<circle class="d">`.

## What do browsers without SVG favicons get?
- After the SVG link: `assets/images/icon-192.png` as a 192 px icon and as `apple-touch-icon`. No per-row PNGs. The Pinegrap Premium screen (`license_check()`, `'favicon' => 'app'`) shows the app icon only.

## Which screens wear the site's icon?
- Screens of `output_header_secure()` (`pg_panel_favicon_visitor_screen()`). The way in and out always: sign-in, forgotten and set password, MFA, device limit, OAuth consent, logout, kiosk, picker frame. Any other screen of that frame: the site's icon unless signed-in staff (role below 3, `pg_panel_favicon_staff()`), who see the Dashboard tile (a panel screen's error, the print views, System Info).
- The site's icon is Site Settings › SEO › Site Icon without the manifest (`pg_panel_favicon_site_links()`); with none set no icon link is printed; installing prints none. The sign-in at a panel address is the site's login page and links the site icon itself (`site-icon.md`).
- Owner (2026-12-19): visitor screens take the site's own icon, so a tab does not reveal the software.

## What happened to the old icons?
- `assets/icons/` (16 names of .ico/.png, many screens naming one that did not exist) was removed and is on `pg_clean_up_file_list()`. The `icon` header property is still accepted by `output_header()`/`output_header_secure()` (about 400 calls) but no longer read.

## How is it tested?
- `tests/panel_favicon_test.php`: every switch row has a drawing, each tile is well-formed XML with both sets, the dot is the only difference, the visitor screens (their title: `visitor-screen-title.md`), the Premium screen, the Cleanup list.
