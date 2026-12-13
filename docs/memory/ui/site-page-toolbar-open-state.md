---
name: site-page-toolbar-open-state
description: When the editor toolbar over a site page opens by itself: the session flag toolbar_enabled, who sets it, and why a panel page ends it (the bar that came up open on every visit, #PRNUM)
module: core
---

## How is the open or closed state remembered?
- `frontend.src.js` (`send_toolbar_state()`) posts `update_toolbar_properties` the moment the bar opens or closes (fetch with `keepalive`, jQuery as the fallback) into `$_SESSION['software']['toolbar_enabled']`; `get_page.php` opens the bar on the next site page when the flag is on.
- It was sent only on `beforeunload` with a synchronous request, which Chromium refuses during page dismissal, so the bar always opened closed on the next page (#2518).
- Switching to edit mode (`update_view_page_mode.php`) also turns the flag off.
- `frontend.min.js` is the hand-made twin: rebuilt with terser like the panel bundles. Its Ctrl shortcuts leave AltGr alone: `ui/ctrl-shortcut-altgr.md`.

## What ends the flag?
- A panel screen opened as a top-level page: `validate_user()` asks `pg_site_toolbar_state_ends()` (`includes/fn/core.php`), true for a `Sec-Fetch-Dest: document` request to any script but `router.php`, `get_page.php` and `toolbar.php`.
- The bar's own frame, a panel screen in a dialog's frame and Ajax calls (`iframe`, `empty`) keep it, so a reload of the site page with the bar open still opens it. A browser that sends no `Sec-Fetch-Dest` keeps the old behaviour.

## What was wrong (#PRNUM)?
- Symptom (owner's report): visiting the site, the bar often came up open over the page without being asked.
- Cause: the open bar covers the whole page, and its menu, page name link, search and bell all lead into the panel (`target="_parent"`). Leaving that way never sent "closed", so after #2518 the flag stayed on and the next site visit in the session opened the bar.
- Pinned in `tests/site_page_toolbar_test.php`.

Related: docs/memory/ui/site-page-toolbar-theme.md, docs/memory/ui/site-page-toolbar-hunt.md
