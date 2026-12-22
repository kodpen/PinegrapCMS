---
name: main-menu-states
description: Main menu on wide screens: expanded / mini / hidden, the one bar button (#menu_mode_toggle) that walks them (the drawer on phones), the cookie, server-drawn classes, Ctrl+D
---

## What are the states?
- lg and up (1024px): `expanded` (labels, `--pg-rail-w-expanded`: 256 px, wider with the browser's text size, at most a quarter of the window), `collapsed` (the rail, `--pg-rail-w` 66 px, the default) and `hidden` (no column, the content takes the width). Below lg the menu is a drawer of its own (`.drawer-open`, not Bootstrap's `.drawer`), open or shut; the drawer never writes the wide-screen state. `backend.src.js` decides drawer mode with `MENU_DRAWER_BREAKPOINT` (1024, the stylesheet's width; keep the two equal).
- A row that opens a panel widens the collapsed rail over the content while the panel is open (`.pg-menu-peek`); that is not a state and writes no cookie (`main-menu-panels.md`). With the menu hidden, `pgMenu.openPanel()` slides it in the same way (`main-menu-panel-scripts.md`).

- How the rail widens and the content follows without a stutter: `main-menu-widening.md`.
- Page Design Studio: the drawer at every width, no bar button (`main-menu-drawer-only.md`).
- A navigator screen (the workspace, the File Manager, the Catalog Manager) is open or the rail only, from a cookie of its own (`main-menu-navigator-screens.md`).

## Which control does what?
- One button, at the left end of the bar (`pg_menu_mode_button()`, `#menu_mode_toggle`, `includes/fn/output.php`). Above lg each click moves on to the next state: mini (collapsed) → open (expanded) → hidden → mini. Below lg it opens and shuts the drawer.
- Its picture is the state it shows: `bi-layout-sidebar-inset` mini, `bi-square-half` open, `bi-layout-sidebar` hidden; on a phone `bi-layout-sidebar` shut, `bi-layout-sidebar-inset` open. Hidden was `bi-square` until the owner asked for another: an empty square read as an unticked check box; hidden and the shut drawer now look the same (`tests/menu_state_test.php`).
- All five are printed and CSS picks one from the container's classes and the width, so nothing flips once the script runs; `paintMenuToggle()` keeps `aria-expanded` and the label ("Menü görünümü: Minik/Açık/Gizli", on a phone "Menüyü göster/gizle") right.
- It replaced, on the owner's request, the bar's show/hide button (`#menu_drawer_toggle`, cookie `softwaremenulast`, gone) and the menu's foot (`pg_menu_mode_switch()`).
- Ctrl+D clicks it. On the front-end toolbar Ctrl+D is still the fullscreen switch. Not a Mac's Ctrl+D in a text field (`pgCtrlKeyEdits()`).

## Where is the state kept?
- Cookie `softwaremenustatus` = expanded | collapsed | hidden, kept a year. `pg_menu_state()` reads it (anything else is collapsed; `tests/menu_state_test.php`) so `output_header()` draws `.expanded` or `.menu-hidden` on `.software-container` before any script. `.menu-hidden` only where the menu takes a column (not on `hide_menu` or drawer-only screens).
- `backend.src.js`: `setMenuState()` writes the cookie, `paintMenuState()` the classes, `paintMenuToggle()` the button, `shownMenuState()` reads the state off the container for the next click; `syncMenuMode()` drops the wide classes on entering drawer mode and repaints from the cookie on leaving it.

## What does hidden do to the layout?
- The grid column goes to 0 and the rail slides out (`translateX(-100%)`), its `visibility: hidden` delayed by the slide so its links leave the tab order; the pocket corner (`.software-sidebar::before/::after`) goes with it. Above lg the bar button's `li` is the rail's width, so its icon sits over the menu icons.

- Below lg the shut drawer is `inert` (`main-menu-drawer-focus.md`).

## What does the tour say?
- Menu step: an arrow row opens its pages in the menu, Back returns, Menu view (top left, Ctrl+D) walks the three states, only narrowing on navigator screens. Narrow step: rings `#menu_mode_toggle`, names Show menu / Hide menu. `PG_TOUR_SHELL_KEY` is `shell.6` (navigator sentence; kept for wording fixes); `shell.5` for the one button, `shell.4` for the earlier controls (#598).
