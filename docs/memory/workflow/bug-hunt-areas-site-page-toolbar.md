---
name: bug-hunt-areas-site-page-toolbar
description: Bug hunt of the editor toolbar over a site page (2026-12-01): open bar shut on slow pages, cookie notice over it, bar inserted twice, Ctrl+E, touch targets; what read clean
module: core
---

## What was the area?
- The editor toolbar a signed-in member of staff sees on a site page: the frame `#software_toolbar` and button box `#software_pinegrap_button_container` drawn by `get_page.php`, the bar `toolbar.php` inside the frame, `frontend.src.js` (opening, shutting, shortcuts) and the bar's part of `backend.src.js`. Not the panel's own top bar (`bug-hunt-areas-toolbar-side-menu.md`).
- On a `setup_sandbox.sh` instance with Playwright at 1,440 and 390 px, light and dark, on the home page, a product, a form page and the cart; no page in the sandbox is built in the Page Design Studio.

## What did it fix?
- A bar left open stayed shut on the next page when the site's own scripts were slow: the opening waited for the frame's load event, bound on the page's DOM ready, which had already passed. The readiness poll starts at once (`frontend.src.js` and the hand-made `frontend.min.js`). Seen with a theme script delayed 4 s.
- The site's cookie notice (`pg_consent.css`, z-index 2147483000) lay over the open bar: the menu's lower rows, the account menu (Sign Out on a phone) and the page panel. The frame's z-index is 2147483100; the notice is back once the bar is shut.
- The bar went in after every `<body` of the page, so a script or comment holding that text gave two bars, one inside the script's string. `pg_insert_after_open_tag()` (`includes/fn/core.php`) puts it in once and skips scripts and comments.
- Ctrl+E inside the open bar found only the edit-mode toggle; on a Page Design Studio page it now opens the editor (`#pg_visual_edit`), as the site page's own shortcut did.
- On touch screens the collapse arrow (18 px) and the SEO panel's close button (about 14 px) are 24 px.
- All pinned in `tests/site_page_toolbar_test.php`.

## What read clean?
- Nothing opens by itself: on load, after a navigation with the bar open, or on hover. The menu button's `aria-expanded="true"` at 1,440 px is the open menu column. Hovering the page name shows its own popover, as `toolbar.php` means it to.
- At 390 px the bar's controls are 44 px, the drawer, account menu, bell and page panel open and shut; no horizontal scroll inside the bar.
- The button box takes the site page's colours, not the panel theme (`ui/site-button-box.md`).

## What was left?
- The demo theme's own header is 433 px wide at 390 (theme, not the bar).
- The open bar covers the whole window: the page under it cannot be used until the bar is shut (double-click on the shade shuts it); the bar is built that way.

Related: docs/memory/ui/site-page-toolbar-theme.md, docs/memory/ui/site-button-box.md, docs/memory/workflow/bug-hunt.md
