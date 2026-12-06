---
name: screen-toolbar-tab-order-wide
description: From 768 px up, where the browser has no reading-flow (Firefox, Safari), backend.src.js moves a .pg-toolbar-rows bar's parts into the drawn order so Tab follows the wide bar
module: output
---

## Why is it needed?
- The shared bar (`ui/screen-toolbar-phone-rows.md`) is written in a phone's row order and placed by `order` from 768 px up. Without `reading-flow` Tab followed the markup: primary, search, ⋯, then back to the secondary tools at the left (WCAG 2.4.3). Issue #13309.

## What does the script do?
- Where `CSS.supports('reading-flow', 'flex-visual')` is false, a script in `backend.src.js` (`pg-toolbar-flow`) moves the rows' parts and loose controls into the bar in their computed `order` (stable) from 768 px up, back below it, on load and when 768 is crossed (#13309).
- A hand-written bar with the same classes gets the same (a part with no `-at-N`, All Orders, has order 0 and keeps its markup place first); `window.pgToolbarFlow(bar)` arranges a bar drawn later; a moved control keeps the focus. Scripts off: Tab follows the phone's rows.
- Pinned by `tests/screen_toolbar_flow_test.php` (Node, stand-in DOM).
- `gap: inherit` on rows and parts: a part moved into the bar inherits the bar's gap, as the dissolved rows passed it on.

Related: ui/screen-toolbar-phone-rows.md, ui/admin-screen-toolbar-rules.md
