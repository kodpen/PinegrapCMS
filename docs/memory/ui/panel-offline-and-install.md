---
name: panel-offline-and-install
description: The panel's offline notice (sw.js answers offline.html when a page load fails), the worker registered on every panel page, "Install Pinegrap" in the account menu; the site manifest is Site Icon's
---

## What does the worker cache?
- Only `offline.html`, a fixed notice with no operator data. No panel page is cached: pages are built per request and per permission, and a cached one would show one operator another's screen.
- Install keeps it in `pg-offline-<v>` (`v` = sw.js's modification time from the registration address); activate drops older `pg-offline-*` caches. If the notice cannot be fetched, install still succeeds, because push must not depend on it.

## When is the notice answered?
- Only for a page load that reads (`mode: navigate`, GET). Other requests, form posts included, never pass through the worker.
- The page comes from the network (navigation preload when the browser has it). The notice is answered only when that fetch throws a network error, never for an error status from the server. It is sent with status 503 and `no-store`.
- Its `{{lang}}`, `{{title}}`, `{{body}}`, `{{retry}}` marks are filled from the texts in the registration address (`offline_title`, `offline_body`, `offline_retry`, `lang`, printed in `#pg-push-config` by `output_header()`, through `lang()`), escaped. English defaults are in `sw.js`. Colours are the panel tokens written out, light and dark, because the stylesheet is not reachable offline.
- The notice goes back by itself (#22872): it asks `session_state.php` (`{{state}}`) when the device comes online, when it is looked at, and every 15 s; an answer loads the page asked for. An installed panel has no address bar.

## Where is the worker registered?
- `pg_sw_register()` in `backend.src.js`, on every panel page with `#pg-push-config`, in a secure context. Before SF7 it was registered only where push was offered.
- Push (`pg_push_init()`) uses the same promise. There must be one address per scope: a second address would replace the worker.

## How does the install hint work?
- `#pg_install_app` in `pg_account_menu()` starts `d-none`. It reads "Install Pinegrap", or "Install as an app" under a private label.
- `beforeinstallprompt` is listened for as the script loads: the event can come before the page is ready. Its default is prevented, so the row offers it instead of the browser's bar, and the row is shown. A click calls `prompt()` once and hides the row; `appinstalled` hides it as well.
- Only Chromium browsers fire `beforeinstallprompt`. Elsewhere the row never shows; iOS keeps the bell's "Add to home screen" hint.
- The panel's manifest (`manifest.php`) names no `orientation`: an installed panel turns with the device, as in the browser (#22872).

## Why does the panel's manifest name paths without a host?
- `start_url`, `scope`, `id` and the shortcuts are built on `PATH . SOFTWARE_DIRECTORY`, never `URL_SCHEME . HOSTNAME_SETTING` (#6100). The manifest is fetched from the host the panel was opened on, and the panel is never redirected to the main host (`MAIN_HOST_REDIRECT` is the front end's). On an alias host (bare domain beside www, an IP) a field on the setting's origin is cross-origin and the browser drops it: the installed panel opened on the page it was installed from, with no shortcuts. `tests/panel_manifest_origin_test.php` scans the file.

## What about the site's manifest?
- No switch and no column (#5065): with Site Settings › SEO › Site Icon set, the site's head links `/site.webmanifest`, which `get_site_icon.php` serves (`platform/site-icon.md`); a template with its own manifest is skipped by `pg_site_icon_declared()`. A site's only service worker is visitor notifications' `site_push_sw.php`, registered when a visitor subscribes (`platform/visitor-push-block.md`, `visitor-push-app-mode.md`).
