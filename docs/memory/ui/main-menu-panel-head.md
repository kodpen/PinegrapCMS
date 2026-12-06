---
name: main-menu-panel-head
description: The head of an open menu panel (Back and the panel's name) sticks at the top of the menu at every scroll position, in every panel and at every width; the Workspace's search sticks under it (#13269)
---

## Where does the panel's head stand?
- `#menu .pg-menu-panel.is-open > .pg-menu-panel-head` is `position: sticky`, `top: -0.5rem`, `z-index: 3`: it stays at the top edge of the menu's scroller (`#menu .menu-body`) in every panel, in the phone drawer and in the wide menu. A sticky box stops inside the scroller's 0.5rem top padding, which the negative top takes back.
- Its fill is the tint laid over `--pg-navbar-bg` (the tint alone let the entries show through), and a 6px ring in `--pg-navbar-bg` covers its rounded corners and the panels' side padding.
- The Workspace's search (`#ws-menu-side .ws-side-head`) sticks under it at `top: 2rem` (the head's 2.5rem less that padding), never over it.
- An entry scrolled to stops clear of them: `scroll-padding-top: 3rem` with a panel open, `5.5rem` in the Workspace panel. The dock at the Workspace list's foot is unchanged (`main-menu-drawer-height.md`). Test: `tests/panel_drawer_height_test.php`.

## Why?
- Owner (2026-12-04, issue #13269, agent channel message 412): in the menu the back button is always fixed at the top; the search may stay at the top as well.
- Before, the head was static and the Workspace's search stuck at `top: 0`. Once the list was scrolled, the search stood where Back had been, so going back meant scrolling to the start first.

Related: docs/memory/ui/main-menu-panels.md, docs/memory/ui/main-menu-drawer-height.md
