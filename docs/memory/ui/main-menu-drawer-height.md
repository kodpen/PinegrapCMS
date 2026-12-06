---
name: main-menu-drawer-height
description: The main menu's height (.software-sidebar): 100dvh where the browser knows it, 100vh as the fallback, so the phone drawer's foot stays on screen while the address bar shows (#13269)
---

## How high is the menu?
- `.software-sidebar` (backend.src.css) is `calc(100vh - var(--pg-navbar-h) + 1px)`, then the same with `100dvh` inside `@supports (height: 100dvh)`. A drawer-only screen with the bar in the drawer is `100vh` then `100dvh` (`main-menu-drawer-only.md`). Test: `tests/panel_drawer_height_test.php`.

## Why not 100vh alone?
- A phone browser's `100vh` is the window with its address bar hidden. While the bar showed, the drawer ran about 56 px under the screen and its scroller `#menu .menu-body` ended there: the Workspace's sticky "Tools" dock (`.ws-side-dock`) lost its second row (Calendar, My calendar, Board, Decisions) for good, and on other screens the menu's last items (#13269; the owner met it in Chrome on Android).

## How is it checked?
- A headless browser has no address bar, so `100vh` and `100dvh` agree there. The fix was checked at 360 × 700 and 360 × 644 (700 less the bar) on the Workspace and two panel screens: the drawer's computed height plus the top bar equals `window.innerHeight` (and `visualViewport.height`), and the last menu item and the last Tools tile stand inside it once the menu is scrolled to the end.

Related: docs/memory/ui/main-menu-states.md, docs/memory/ui/panel-layout-pitfalls.md
