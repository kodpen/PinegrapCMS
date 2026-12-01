---
name: bug-hunt-areas-toolbar-side-menu
description: Bug hunt of the panel's top bar and main menu (2026-12-01): menus opening by themselves, the phone at 390 px; the drawer's scroll and cut-off panel entries fixed, what read clean
---

## What was the area?
- The panel's top bar (`#header`, `output_header()`) and the main menu (rail, open, hidden, phone drawer, panels), with two points from the architect: menus or panels that open by themselves (on load, on hover, after a redraw) and the phone at 390 px (reach, overflow, closing, touch targets).
- On a `setup_sandbox.sh` instance with Playwright at 1,440 and 390 px, light and dark, and at 360 to 1,280 px for the bar; then `backend.src.js` (the drawer, the states, the panels, `pgMenu`) and the menu CSS.

## What did it fix? (PR #12698)
- On a phone, a scroll past the end of the open drawer's list moved the page under the scrim (scroll chaining): `#menu .menu-body` now has `overscroll-behavior: contain` below lg and on drawer-only screens (`ui/main-menu-drawer-focus.md`).
- Panel entries with a long name ("Öne Çıkan ve Yeni Öğeleri Düzenle", "Ürün Envanter Miktarı Azaltma") were cut off mid-word at the panel's edge: they carry `.btn`, whose `white-space` is nowrap. The entry rule sets `white-space: normal`, so they wrap beside the icon as meant (`ui/main-menu-panels.md`). Both in `tests/menu_drawer_scroll_test.php`.

## What read clean?
- Nothing opens by itself on load on eight screens at either width: no menu, popover or drawer; the Workspace list opens only on the Workspace's own screens (`data-pg-menu-auto`), inside the shut drawer on a phone. The dashboard's first-day dialog and the frame tour are their own screens' (the tour opens the drawer for its menu step and shuts it on the next).
- No hover opens a header or menu layer: header buttons and menu rows are `.no-popover` or menu toggles; only Go to Site shows its tooltip. A tapped header control leaves no tooltip behind on touch.
- The cookie states (expanded, hidden, collapsed) on a phone and a wide screen, a navigator screen included: icon, `aria-expanded`, `inert`, no flash of the drawer.
- Phone: the bar fits from 360 to 1,023 px with no horizontal scroll, its controls 44 px; the drawer shuts on the scrim, Escape (focus back on the button), focus leaving, the account menu; search, Site Settings and the bell shut it; the account sheet's form takes typing and stays open.
- Not changed: menu rows are 40 px high on a phone (above the 24 px minimum); the tour's top-bar step names the screen's title, which the phone bar hides (wording only).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-screen-main-menu.md, docs/memory/workflow/bug-hunt-areas-main-menu-redraw.md
